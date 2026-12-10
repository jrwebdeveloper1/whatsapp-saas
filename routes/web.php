<?php

use App\Http\Controllers\MediaProxyController;
use App\Http\Controllers\PasswordSetupController;
use App\Http\Controllers\TeamInvitationController;
use App\Http\Controllers\Webhooks\MetaDataDeletionController;
use App\Livewire\Auth\Login;
use App\Livewire\Dashboard;
use App\Livewire\Modules\BillingInvoicing;
use App\Livewire\Modules\CampaignWizard;
use App\Livewire\Modules\ChatbotBuilder;
use App\Livewire\Modules\ContactsManager;
use App\Livewire\Modules\ModulePlaceholder;
use App\Livewire\Modules\PublicApiManager;
use App\Livewire\Modules\ReportsDashboard;
use App\Livewire\Modules\SharedInbox;
use App\Livewire\Modules\TemplateBuilder;
use App\Livewire\Modules\WhiteLabelSettings;
use App\Livewire\Settings\TenantModules;
use App\Livewire\Settings\WhatsAppConnections;
use App\Livewire\SuperAdmin\CustomerDirectory;
use App\Livewire\SuperAdmin\FailedWebhooksInspector;
use App\Livewire\SuperAdmin\GlobalModules;
use App\Livewire\SuperAdmin\RateCardManager;
use App\Livewire\SuperAdmin\SystemSettings;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/privacy-policy', 'legal.privacy-policy')->name('legal.privacy');
Route::view('/terms-of-service', 'legal.terms-of-service')->name('legal.terms');
Route::get('/meta/data-deletion/{code}', [MetaDataDeletionController::class, 'status'])->name('meta.deletion-status');

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/media/proxy/{message}', [MediaProxyController::class, 'show'])
    ->middleware('signed')
    ->name('media.proxy');

Route::get('/invitations/accept/{token}', [TeamInvitationController::class, 'accept'])
    ->middleware('signed')
    ->name('invitations.accept');

Route::get('/password-setup/{user}', [PasswordSetupController::class, 'show'])
    ->middleware('signed')
    ->name('password.setup');
Route::post('/password-setup/{user}', [PasswordSetupController::class, 'store'])
    ->middleware('signed');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::post('/logout', function (Request $request, AuditLogger $auditLogger) {
    $user = $request->user();

    if ($user) {
        $auditLogger->log(
            action: 'auth.logout',
            auditable: $user,
            tenantId: $user->current_tenant_id,
            userId: $user->id,
        );
    }

    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/settings/modules', TenantModules::class)->name('settings.modules');
    Route::get('/settings/whatsapp', WhatsAppConnections::class)->name('settings.whatsapp');

    Route::post('/tenant/switch', function (Request $request, AuditLogger $auditLogger) {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ]);

        $user = $request->user();
        $tenant = Tenant::findOrFail($validated['tenant_id']);

        if (! $user->belongsToTenant($tenant)) {
            abort(403, 'You do not have access to that workspace.');
        }

        $previousTenantId = $user->current_tenant_id;
        $user->forceFill(['current_tenant_id' => $tenant->id])->saveQuietly();
        $request->session()->put('current_tenant_id', $tenant->id);

        $auditLogger->log(
            action: 'tenant.switched',
            auditable: $tenant,
            oldValues: ['tenant_id' => $previousTenantId],
            newValues: ['tenant_id' => $tenant->id],
            tenantId: $tenant->id,
            userId: $user->id,
        );

        return redirect()->back();
    })->name('tenant.switch');

    Route::get('/m/campaigns', CampaignWizard::class)
        ->middleware('module:campaigns')
        ->name('modules.campaigns');

    Route::get('/m/contacts', ContactsManager::class)
        ->middleware('module:contacts')
        ->name('modules.contacts');

    Route::get('/m/shared_inbox', SharedInbox::class)
        ->middleware('module:shared_inbox')
        ->name('modules.shared_inbox');

    Route::get('/m/chatbot', ChatbotBuilder::class)
        ->middleware('module:chatbot')
        ->name('modules.chatbot');

    Route::get('/m/public_api', PublicApiManager::class)
        ->middleware('module:public_api')
        ->name('modules.public_api');

    Route::get('/m/reports', ReportsDashboard::class)
        ->middleware('module:reports')
        ->name('modules.reports');

    Route::get('/m/billing_invoicing', BillingInvoicing::class)
        ->middleware('module:billing_invoicing')
        ->name('modules.billing_invoicing');

    Route::post('/waba/switch', function (Request $request, \App\Services\TenantContext $tenantContext) {
        $validated = $request->validate(['waba_account_id' => ['nullable', 'integer']]);
        $id = $validated['waba_account_id'] ?? null;
        if ($id) {
            \App\Models\WabaAccount::forTenant($tenantContext->getTenant())->findOrFail($id);
            $request->session()->put('current_waba_account_id', (int) $id);
        } else {
            $request->session()->forget('current_waba_account_id');
        }

        return redirect()->back();
    })->name('waba.switch');

    Route::get('/m/white_label', WhiteLabelSettings::class)
        ->middleware('module:white_label')
        ->name('modules.white_label');

    Route::get('/m/templates', TemplateBuilder::class)
        ->middleware('module:templates')
        ->name('modules.templates');

    foreach (array_keys(config('modules', [])) as $moduleKey) {
        if (in_array($moduleKey, ['campaigns', 'contacts', 'templates', 'shared_inbox', 'chatbot', 'public_api', 'reports', 'billing_invoicing', 'white_label'], true)) {
            continue;
        }
        Route::get("/m/{$moduleKey}", ModulePlaceholder::class)
            ->middleware("module:{$moduleKey}")
            ->defaults('moduleKey', $moduleKey)
            ->name("modules.{$moduleKey}");
    }
});

Route::middleware(['auth', 'tenant', 'super_admin'])->prefix('super-admin')->group(function () {
    Route::get('/modules', GlobalModules::class)->name('super-admin.modules');
    Route::get('/failed-webhooks', FailedWebhooksInspector::class)->name('super-admin.failed-webhooks');
    Route::get('/rate-cards', RateCardManager::class)->name('super-admin.rate-cards');
});

Route::middleware(['auth', 'tenant', 'super_admin'])->group(function () {
    Route::get('/admin/tenants', CustomerDirectory::class)->name('admin.tenants');
    Route::get('/admin/settings', SystemSettings::class)->name('admin.settings');
});

Route::post('/admin/impersonation/exit', function (Request $request, AuditLogger $auditLogger) {
    $impersonatedTenantId = $request->session()->pull('impersonated_tenant_id');
    $request->session()->forget('impersonator_id');

    $auditLogger->log(
        action: 'support.impersonation_exited',
        tenantId: $impersonatedTenantId ? (int) $impersonatedTenantId : null,
        userId: auth()->id(),
    );

    return redirect()->route('admin.tenants');
})->middleware(['auth', 'super_admin'])->name('admin.impersonation.exit');

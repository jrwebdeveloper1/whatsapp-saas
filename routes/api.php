<?php

use App\Http\Controllers\Api\V1\PublicApiController;
use App\Http\Controllers\Webhooks\MetaDataDeletionController;
use App\Http\Controllers\Webhooks\MetaWebhookController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/webhooks/meta', [MetaWebhookController::class, 'verify'])
    ->name('webhooks.meta.verify');
Route::post('/webhooks/meta', [MetaWebhookController::class, 'ingest'])
    ->name('webhooks.meta.ingest');

Route::get('/webhooks/whatsapp/{wabaAccount}', [WhatsAppWebhookController::class, 'verify'])
    ->name('webhooks.whatsapp');
Route::post('/webhooks/whatsapp/{wabaAccount}', [WhatsAppWebhookController::class, 'handle']);

Route::post('/webhooks/razorpay', [PaymentWebhookController::class, 'razorpay'])->name('webhooks.razorpay');
Route::post('/webhooks/stripe', [PaymentWebhookController::class, 'stripe'])->name('webhooks.stripe');
Route::post('/meta/data-deletion', [MetaDataDeletionController::class, 'handle'])->name('meta.data-deletion');

Route::middleware(['api_key', 'tenant', 'module:public_api'])->prefix('v1')->group(function () {
    Route::get('/me', function (Request $request, TenantContext $tenantContext) {
        $tenant = $tenantContext->getTenant();
        $user = $request->user();

        return response()->json([
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_super_admin' => $user->isSuperAdmin(),
            ] : null,
            'tenant' => [
                'id' => $tenant?->id,
                'uuid' => $tenant?->uuid,
                'slug' => $tenant?->slug,
                'name' => $tenant?->name,
            ],
            'role' => $user?->roleForTenant($tenant)?->value,
        ]);
    });

    Route::get('/modules', function (TenantContext $tenantContext, ModuleManager $moduleManager) {
        return response()->json([
            'modules' => $moduleManager->getModulesForTenant($tenantContext->getTenant())->values(),
        ]);
    });

    Route::post('/messages/send', [PublicApiController::class, 'sendMessage'])
        ->middleware('api_key:messages:send');
    Route::get('/templates', [PublicApiController::class, 'listTemplates'])
        ->middleware('api_key:templates:read');
    Route::post('/contacts/upsert', [PublicApiController::class, 'upsertContact'])
        ->middleware('api_key:contacts:write');
    Route::get('/messages/{wamid}', [PublicApiController::class, 'getMessageStatus'])
        ->middleware('api_key:messages:read');
});

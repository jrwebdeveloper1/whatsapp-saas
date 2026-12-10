<?php

namespace App\Livewire\Auth;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Sign in — PulseWA')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function authenticate(AuditLogger $auditLogger): void
    {
        $credentials = $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $this->remember)) {
            $auditLogger->log(
                action: 'auth.login_failed',
                metadata: ['email' => $this->email],
            );

            $this->addError('email', 'Invalid email or password.');

            return;
        }

        session()->regenerate();

        $user = Auth::user();

        if (! $user->isSuperAdmin()) {
            $tenant = $user->currentTenant ?? $user->tenants()->first();
            if ($tenant && $tenant->isSuspended()) {
                $activeTenant = $user->tenants()->where('status', '!=', 'suspended')->first();
                if (! $activeTenant) {
                    Auth::logout();
                    session()->invalidate();
                    session()->regenerateToken();

                    $auditLogger->log(
                        action: 'auth.login_blocked_suspended',
                        auditable: $tenant,
                        tenantId: $tenant->id,
                        userId: $user->id,
                    );

                    $this->addError('email', 'Your workspace is currently suspended.');

                    return;
                }

                $user->forceFill(['current_tenant_id' => $activeTenant->id])->saveQuietly();
            }
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        if ($user->current_tenant_id) {
            session()->put('current_tenant_id', $user->current_tenant_id);
        }

        $auditLogger->log(
            action: 'auth.login',
            auditable: $user,
            tenantId: $user->current_tenant_id,
            userId: $user->id,
        );

        $this->redirectIntended(route('dashboard'), navigate: true);
    }

    public function quickLogin(string $email, AuditLogger $auditLogger): void
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(403);
        }

        $this->email = $email;
        $this->password = 'password';
        $this->authenticate($auditLogger);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}

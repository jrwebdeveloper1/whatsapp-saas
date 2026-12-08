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

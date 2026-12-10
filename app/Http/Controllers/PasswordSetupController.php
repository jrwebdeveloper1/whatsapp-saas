<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PasswordSetupController extends Controller
{
    public function show(Request $request, User $user): View
    {
        return view('auth.password-setup', [
            'user' => $user,
            'postUrl' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        $auditLogger->log(
            action: 'auth.password_setup_completed',
            auditable: $user,
            tenantId: $user->current_tenant_id,
            userId: $user->id,
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}

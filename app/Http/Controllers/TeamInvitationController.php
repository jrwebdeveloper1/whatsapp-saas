<?php

namespace App\Http\Controllers;

use App\Models\Scopes\TenantScope;
use App\Models\TeamInvitation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TeamInvitationController extends Controller
{
    public function accept(Request $request, string $token, PlanQuotaService $quotaService): RedirectResponse
    {
        $invitation = TeamInvitation::withoutGlobalScope(TenantScope::class)
            ->where('token', $token)
            ->whereNull('accepted_at')
            ->firstOrFail();

        if ($invitation->isExpired()) {
            abort(403, 'This team invitation has expired.');
        }

        $tenant = Tenant::findOrFail($invitation->tenant_id);
        $quotaService->assertWithinQuota($tenant, 'agents');

        $user = Auth::user() ?? User::where('email', $invitation->email)->first();
        if (! $user) {
            return redirect()->route('login')->with('status', 'Please sign in or register with ' . $invitation->email . ' to accept.');
        }

        $tenant->users()->syncWithoutDetaching([
            $user->id => [
                'role' => $invitation->role,
                'permissions_json' => json_encode($invitation->permissions_json ?? []),
                'joined_at' => now(),
            ],
        ]);

        $invitation->forceFill(['accepted_at' => now()])->save();

        return redirect()->route('dashboard');
    }
}

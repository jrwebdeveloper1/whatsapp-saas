<?php

namespace App\Services\Billing;

use App\Models\ChatbotFlow;
use App\Models\Contact;
use App\Models\Plan;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\WabaAccount;
use App\Services\ModuleManager;
use RuntimeException;

class PlanQuotaService
{
    public function __construct(
        private readonly ModuleManager $moduleManager,
    ) {}

    public function assignPlan(Tenant $tenant, Plan $plan): Subscription
    {
        $subscription = Subscription::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'plan_id' => $plan->id,
                'status' => 'active',
                'current_period_ends_at' => now()->addMonth(),
            ]
        );

        $included = $plan->included_modules_json ?? [];
        if ($included !== []) {
            foreach (array_keys(config('modules', [])) as $moduleKey) {
                $this->moduleManager->setForTenant($moduleKey, $tenant, in_array($moduleKey, $included, true));
            }
        }

        return $subscription;
    }

    public function canAddResource(Tenant $tenant, string $resource): bool
    {
        if (! $this->moduleManager->isEnabled('billing_invoicing', $tenant)) {
            return true;
        }

        $subscription = Subscription::withoutGlobalScope(TenantScope::class)
            ->with('plan')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->first();

        if (! $subscription || ! $subscription->plan) {
            return true;
        }

        $plan = $subscription->plan;

        return match ($resource) {
            'agents' => $tenant->users()->count() < $plan->max_agents,
            'waba_numbers' => WabaAccount::forTenant($tenant)->count() < $plan->max_waba_numbers,
            'contacts' => Contact::forTenant($tenant)->count() < $plan->max_contacts,
            'active_flows' => ChatbotFlow::forTenant($tenant)->where('is_active', true)->count() < $plan->max_active_flows,
            default => true,
        };
    }

    public function assertWithinQuota(Tenant $tenant, string $resource): void
    {
        if (! $this->canAddResource($tenant, $resource)) {
            throw new RuntimeException("Subscription quota exceeded for [{$resource}]. Upgrade your plan to add more.");
        }
    }
}

<?php

namespace App\Services\Billing;

use App\Models\Message;
use App\Models\MonthlyServiceQuota;
use App\Models\PricingRate;
use App\Models\Scopes\TenantScope;
use App\Models\WalletTransaction;
use App\Services\ModuleManager;

class MessageBillingService
{
    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly WalletService $walletService,
    ) {}

    public function billDeliveredMessage(
        Message $message,
        string $category = 'service',
        string $countryCode = '*',
        string $currency = 'USD',
    ): bool {
        if (! $this->moduleManager->isEnabled('billing_invoicing', $message->tenant_id)) {
            return false;
        }

        if (! $message->is_billable || in_array($message->origin, ['mobile_app', 'history_backfill'], true)) {
            return false;
        }

        if ($message->conversation && $message->conversation->hasFreeEntryPoint()) {
            return false;
        }

        if ($category === 'service') {
            $quota = MonthlyServiceQuota::withoutGlobalScope(TenantScope::class)->firstOrCreate(
                [
                    'waba_account_id' => $message->waba_account_id,
                    'year_month' => now()->format('Y-m'),
                ],
                [
                    'tenant_id' => $message->tenant_id,
                    'free_used' => 0,
                ]
            );

            if ($quota->free_used < MonthlyServiceQuota::FREE_MONTHLY_LIMIT) {
                $quota->increment('free_used');

                return false;
            }
        }

        $rate = PricingRate::where('is_active', true)
            ->where('category', $category)
            ->where('currency', $currency)
            ->whereIn('country_code', [$countryCode, '*'])
            ->orderByRaw("CASE WHEN country_code = '*' THEN 1 ELSE 0 END")
            ->first();

        $costCents = $rate ? $rate->totalCents() : WalletService::DEFAULT_MESSAGE_COST_CENTS;
        $tenant = $message->wabaAccount?->tenant;

        if (! $tenant || ! $this->walletService->atomicDeduct($tenant, $costCents)) {
            return false;
        }

        WalletTransaction::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'waba_account_id' => $message->waba_account_id,
            'message_id' => $message->id,
            'type' => 'debit',
            'gateway' => 'system',
            'amount_cents' => -$costCents,
            'currency' => $currency,
            'description' => "Delivered {$category} message ({$message->wamid})",
        ]);

        return true;
    }
}

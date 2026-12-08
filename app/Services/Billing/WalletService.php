<?php

namespace App\Services\Billing;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

class WalletService
{
    public const DEFAULT_MESSAGE_COST_CENTS = 100;

    public function walletKey(int $tenantId): string
    {
        return "wallet:balance:{$tenantId}";
    }

    public function seedBalance(Tenant $tenant, int $cents): void
    {
        $settings = $tenant->settings_json ?? [];
        $settings['wallet_balance_cents'] = $cents;
        $tenant->forceFill(['settings_json' => $settings])->save();

        $key = $this->walletKey($tenant->id);

        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                Redis::set($key, $cents);

                return;
            }
        } catch (Throwable) {
        }

        Cache::forever($key, $cents);
    }

    public function getBalance(Tenant $tenant): int
    {
        $key = $this->walletKey($tenant->id);

        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                $val = Redis::get($key);
                if ($val !== null && $val !== false) {
                    return (int) $val;
                }
            }
        } catch (Throwable) {
        }

        if (Cache::has($key)) {
            return (int) Cache::get($key, 0);
        }

        $dbBalance = (int) ($tenant->settings_json['wallet_balance_cents'] ?? 0);
        Cache::forever($key, $dbBalance);

        return $dbBalance;
    }

    public function atomicDeduct(Tenant $tenant, int $costCents = self::DEFAULT_MESSAGE_COST_CENTS): bool
    {
        $key = $this->walletKey($tenant->id);

        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                if (Redis::exists($key) === 0) {
                    $this->seedBalance($tenant, (int) ($tenant->settings_json['wallet_balance_cents'] ?? 0));
                }

                $lua = <<<'LUA'
local bal = tonumber(redis.call('GET', KEYS[1]) or 0)
local cost = tonumber(ARGV[1])
if bal >= cost and bal > 0 then
    redis.call('DECRBY', KEYS[1], cost)
    return 1
end
return 0
LUA;

                return (int) Redis::eval($lua, 1, $key, $costCents) === 1;
            }
        } catch (Throwable) {
        }

        $lock = Cache::lock("wallet_lock:{$tenant->id}", 5);
        if (! $lock->get()) {
            return false;
        }

        try {
            $balance = $this->getBalance($tenant);
            if ($balance <= 0 || $balance < $costCents) {
                return false;
            }

            Cache::forever($key, $balance - $costCents);

            return true;
        } finally {
            $lock->release();
        }
    }

    public function credit(Tenant $tenant, int $cents): int
    {
        $newBalance = $this->getBalance($tenant) + $cents;
        $this->seedBalance($tenant, $newBalance);

        return $newBalance;
    }
}

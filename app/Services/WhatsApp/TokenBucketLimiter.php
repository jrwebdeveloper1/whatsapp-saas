<?php

namespace App\Services\WhatsApp;

use App\Models\WabaAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

class TokenBucketLimiter
{
    public const COEXISTENCE_MPS = 18;

    public const CLOUD_API_MPS = 80;

    public function limitFor(WabaAccount $account): int
    {
        return $account->isCoexistence()
            ? self::COEXISTENCE_MPS
            : self::CLOUD_API_MPS;
    }

    public function acquire(WabaAccount $account): bool
    {
        $limit = $this->limitFor($account);
        $key = "waba_rate:{$account->phone_number_id}:" . now()->timestamp;

        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                $lua = <<<'LUA'
local current = tonumber(redis.call('INCR', KEYS[1]))
if current == 1 then
    redis.call('EXPIRE', KEYS[1], 2)
end
if current <= tonumber(ARGV[1]) then
    return 1
end
return 0
LUA;

                return (int) Redis::eval($lua, 1, $key, $limit) === 1;
            }
        } catch (Throwable) {
            // Fall through to Cache-based atomic counter in non-Redis environments.
        }

        $lock = Cache::lock("lock:{$key}", 2);
        if (! $lock->get()) {
            return false;
        }

        try {
            $current = (int) Cache::get($key, 0);
            if ($current >= $limit) {
                return false;
            }
            Cache::put($key, $current + 1, 2);

            return true;
        } finally {
            $lock->release();
        }
    }
}

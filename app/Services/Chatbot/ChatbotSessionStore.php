<?php

namespace App\Services\Chatbot;

use Illuminate\Support\Facades\Cache;

class ChatbotSessionStore
{
    public const TTL_HOURS = 24;

    private function key(int $wabaAccountId, string $waId): string
    {
        return "chatbot_session:{$wabaAccountId}:{$waId}";
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $wabaAccountId, string $waId): ?array
    {
        $val = Cache::get($this->key($wabaAccountId, $waId));

        return is_array($val) ? $val : null;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function put(int $wabaAccountId, string $waId, array $session): void
    {
        Cache::put($this->key($wabaAccountId, $waId), $session, now()->addHours(self::TTL_HOURS));
    }

    public function forget(int $wabaAccountId, string $waId): void
    {
        Cache::forget($this->key($wabaAccountId, $waId));
    }

    /**
     * Redis/Cache bot-to-bot loop breaker: triggers if >5 turns in 60s or 3 identical texts in a row.
     */
    public function recordTurnAndCheckLoop(int $wabaAccountId, string $waId, string $inboundBody): bool
    {
        $loopKey = "chatbot_loop:{$wabaAccountId}:{$waId}";
        $state = Cache::get($loopKey, ['timestamps' => [], 'texts' => []]);
        $now = now()->timestamp;
        $cutoff = $now - 60;

        $timestamps = array_values(array_filter(
            (array) ($state['timestamps'] ?? []),
            fn ($ts) => (int) $ts >= $cutoff
        ));
        $timestamps[] = $now;

        $normalized = strtolower(trim($inboundBody));
        $texts = (array) ($state['texts'] ?? []);
        if ($normalized !== '') {
            $texts[] = $normalized;
            $texts = array_slice($texts, -3);
        }

        Cache::put($loopKey, ['timestamps' => $timestamps, 'texts' => $texts], now()->addMinutes(5));

        if (count($timestamps) > 5) {
            return true;
        }

        if (count($texts) === 3 && count(array_unique($texts)) === 1) {
            return true;
        }

        return false;
    }
}

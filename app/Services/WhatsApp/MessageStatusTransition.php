<?php

namespace App\Services\WhatsApp;

class MessageStatusTransition
{
    /**
     * @var array<string, int>
     */
    private const RANKS = [
        'pending' => 0,
        'queued' => 1,
        'received' => 1,
        'sent' => 2,
        'delivered' => 3,
        'read' => 4,
    ];

    public function canTransition(string $current, string $next): bool
    {
        $current = strtolower($current);
        $next = strtolower($next);

        if ($current === $next) {
            return false;
        }

        if ($next === 'failed') {
            return in_array($current, ['pending', 'queued', 'received', 'sent'], true);
        }

        if (! isset(self::RANKS[$current], self::RANKS[$next])) {
            return false;
        }

        return self::RANKS[$next] > self::RANKS[$current];
    }
}

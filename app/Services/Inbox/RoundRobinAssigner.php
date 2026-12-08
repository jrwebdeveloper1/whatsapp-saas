<?php

namespace App\Services\Inbox;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class RoundRobinAssigner
{
    public function assignNextAgent(Conversation $conversation): ?User
    {
        if ($conversation->assigned_agent_id !== null) {
            return $conversation->assignedAgent;
        }

        $agents = $conversation->tenant
            ? $conversation->tenant->users()->orderBy('users.id')->get()
            : collect();

        if ($agents->isEmpty()) {
            return null;
        }

        $key = "round_robin_idx:{$conversation->tenant_id}";
        $idx = (int) Cache::get($key, 0);
        $selected = $agents->values()->get($idx % $agents->count());
        Cache::forever($key, ($idx + 1) % $agents->count());

        if ($selected) {
            $conversation->forceFill(['assigned_agent_id' => $selected->id])->save();
        }

        return $selected;
    }
}

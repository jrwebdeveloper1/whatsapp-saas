<?php

use App\Models\Conversation;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('tenant.{tenantId}', function (User $user, int $tenantId): bool {
    if ($user->isSuperAdmin()) {
        return true;
    }

    return $user->tenants()->where('tenants.id', $tenantId)->exists();
});

Broadcast::channel('conversation.{conversationId}', function (User $user, int $conversationId): array|false {
    $conversation = Conversation::withoutGlobalScope(TenantScope::class)->find($conversationId);
    if (! $conversation) {
        return false;
    }

    if (! $user->isSuperAdmin() && ! $user->tenants()->where('tenants.id', $conversation->tenant_id)->exists()) {
        return false;
    }

    return ['id' => $user->id, 'name' => $user->name];
});

<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageReceived implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $queue = 'webhooks-realtime';

    public function __construct(
        public readonly int $tenantId,
        public readonly int $messageId,
        public readonly int $conversationId,
        public readonly int $wabaAccountId,
        public readonly string $origin,
        public readonly string $type,
    ) {}

    public static function fromMessage(Message $message): self
    {
        return new self(
            tenantId: $message->tenant_id,
            messageId: $message->id,
            conversationId: $message->conversation_id,
            wabaAccountId: $message->waba_account_id,
            origin: $message->origin,
            type: $message->type,
        );
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tenant.{$this->tenantId}"),
        ];
    }
}

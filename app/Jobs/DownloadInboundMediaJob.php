<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\Scopes\TenantScope;
use App\Services\WhatsApp\WabaMediaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DownloadInboundMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly int $messageId,
    ) {}

    public function handle(WabaMediaService $mediaService): void
    {
        $message = Message::withoutGlobalScope(TenantScope::class)
            ->with('wabaAccount')
            ->find($this->messageId);

        if (! $message || empty($message->media_id) || ! empty($message->media_path)) {
            return;
        }

        $mediaService->downloadAndStore($message);
    }
}

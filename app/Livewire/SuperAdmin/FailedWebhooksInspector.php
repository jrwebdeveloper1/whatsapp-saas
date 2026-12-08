<?php

namespace App\Livewire\SuperAdmin;

use App\Jobs\ProcessMetaWebhookJob;
use App\Models\FailedWebhook;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Failed Webhooks DLQ — Super Admin')]
class FailedWebhooksInspector extends Component
{
    public string $statusFilter = 'failed';

    public string $queueFilter = 'all';

    public ?int $inspectingId = null;

    public function inspect(int $id): void
    {
        $this->inspectingId = $this->inspectingId === $id ? null : $id;
    }

    public function replay(int $id, AuditLogger $auditLogger): void
    {
        $failed = FailedWebhook::findOrFail($id);

        $targetQueue = $failed->queue ?: 'webhooks-realtime';
        ProcessMetaWebhookJob::dispatch($failed->payload_json, $targetQueue)
            ->onQueue($targetQueue);

        $failed->forceFill([
            'status' => 'replayed',
            'replayed_at' => now(),
            'attempts' => $failed->attempts + 1,
        ])->save();

        $auditLogger->log(
            action: 'dlq.webhook_replayed',
            auditable: $failed,
            newValues: ['queue' => $targetQueue, 'attempts' => $failed->attempts],
            tenantId: $failed->tenant_id,
            userId: auth()->id(),
        );

        $this->dispatch('toast', [
            'title' => 'Webhook replayed',
            'message' => "Payload #{$failed->id} re-dispatched to [{$targetQueue}].",
            'type' => 'success',
        ]);
    }

    public function markResolved(int $id): void
    {
        $failed = FailedWebhook::findOrFail($id);
        $failed->forceFill(['status' => 'resolved'])->save();

        $this->dispatch('toast', [
            'title' => 'Marked resolved',
            'message' => "DLQ entry #{$failed->id} marked as resolved.",
            'type' => 'success',
        ]);
    }

    public function render()
    {
        $records = FailedWebhook::query()
            ->with(['tenant', 'wabaAccount'])
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->queueFilter !== 'all', fn ($q) => $q->where('queue', $this->queueFilter))
            ->latest('failed_at')
            ->limit(50)
            ->get();

        $inspected = $this->inspectingId ? FailedWebhook::find($this->inspectingId) : null;

        return view('livewire.super-admin.failed-webhooks-inspector', [
            'records' => $records,
            'inspected' => $inspected,
        ])->layoutData(['header' => 'Super Admin · Failed Webhooks DLQ']);
    }
}

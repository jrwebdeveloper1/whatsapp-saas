<?php

namespace App\Jobs;

use App\Services\AuditLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMetaDataDeletionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $metaUserId,
        public readonly string $confirmationCode,
    ) {}

    public function handle(AuditLogger $auditLogger): void
    {
        $auditLogger->log(
            action: 'meta.data_deletion_completed',
            metadata: [
                'meta_user_id' => $this->metaUserId,
                'confirmation_code' => $this->confirmationCode,
            ],
        );
    }
}

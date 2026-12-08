<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FailedWebhook extends Model
{
    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'queue',
        'job_class',
        'payload_json',
        'exception_message',
        'exception_trace',
        'attempts',
        'status',
        'replayed_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'attempts' => 'integer',
            'replayed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }
}

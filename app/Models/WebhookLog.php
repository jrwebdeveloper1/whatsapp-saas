<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'event_type',
        'payload_json',
        'status',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'received_at' => 'datetime',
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

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantWebhookDelivery extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'endpoint_id',
        'event',
        'payload_json',
        'status',
        'http_status',
        'response_body',
        'attempts',
        'delivered_at',
        'next_retry_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'http_status' => 'integer',
            'attempts' => 'integer',
            'delivered_at' => 'datetime',
            'next_retry_at' => 'datetime',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(TenantWebhookEndpoint::class, 'endpoint_id');
    }
}

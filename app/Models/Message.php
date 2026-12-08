<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'conversation_id',
        'contact_id',
        'wamid',
        'context_wamid',
        'direction',
        'origin',
        'type',
        'body',
        'reaction_emoji',
        'media_id',
        'media_path',
        'media_mime_type',
        'media_size',
        'status',
        'is_billable',
        'referral_json',
        'payload_json',
        'sent_at',
        'delivered_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'is_billable' => 'boolean',
            'media_size' => 'integer',
            'referral_json' => 'array',
            'payload_json' => 'array',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }
}

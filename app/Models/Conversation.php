<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'contact_id',
        'assigned_agent_id',
        'status',
        'bot_paused',
        'bot_paused_by',
        'last_message_at',
        'window_expires_at',
        'free_entry_point_until',
    ];

    protected function casts(): array
    {
        return [
            'bot_paused' => 'boolean',
            'last_message_at' => 'datetime',
            'window_expires_at' => 'datetime',
            'free_entry_point_until' => 'datetime',
        ];
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    public function hasOpenWindow(): bool
    {
        return ($this->window_expires_at !== null && $this->window_expires_at->isFuture())
            || $this->hasFreeEntryPoint();
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function hasFreeEntryPoint(): bool
    {
        return $this->free_entry_point_until !== null && $this->free_entry_point_until->isFuture();
    }
}

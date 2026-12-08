<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'wa_id',
        'phone',
        'phone_e164',
        'name',
        'profile_name',
        'attributes_json',
        'tags_json',
        'opted_in',
        'opted_out_at',
        'last_inbound_at',
        'anonymized_at',
    ];

    protected function casts(): array
    {
        return [
            'attributes_json' => 'array',
            'tags_json' => 'array',
            'opted_in' => 'boolean',
            'opted_out_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}

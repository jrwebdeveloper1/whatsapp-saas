<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatbotFlow extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'name',
        'trigger_type',
        'trigger_value',
        'nodes_json',
        'edges_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'nodes_json' => 'array',
            'edges_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppTemplate extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'meta_template_id',
        'name',
        'language',
        'category',
        'components_json',
        'status',
        'rejected_reason',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'components_json' => 'array',
        ];
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyServiceQuota extends Model
{
    use BelongsToTenant;

    public const FREE_MONTHLY_LIMIT = 1000;

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'year_month',
        'free_used',
    ];

    protected function casts(): array
    {
        return [
            'free_used' => 'integer',
        ];
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }
}

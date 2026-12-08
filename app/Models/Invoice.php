<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'invoice_number',
        'currency',
        'subtotal_cents',
        'tax_cents',
        'total_cents',
        'gstin',
        'status',
        'line_items_json',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'line_items_json' => 'array',
            'issued_at' => 'datetime',
        ];
    }
}

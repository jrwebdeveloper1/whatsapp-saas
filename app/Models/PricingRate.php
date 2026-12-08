<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PricingRate extends Model
{
    protected $fillable = [
        'country_code',
        'category',
        'currency',
        'meta_cost_cents',
        'saas_markup_cents',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'meta_cost_cents' => 'integer',
            'saas_markup_cents' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function totalCents(): int
    {
        return $this->meta_cost_cents + $this->saas_markup_cents;
    }
}

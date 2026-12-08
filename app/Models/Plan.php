<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'price_monthly_cents',
        'max_agents',
        'max_waba_numbers',
        'max_contacts',
        'max_active_flows',
        'included_modules_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly_cents' => 'integer',
            'max_agents' => 'integer',
            'max_waba_numbers' => 'integer',
            'max_contacts' => 'integer',
            'max_active_flows' => 'integer',
            'included_modules_json' => 'array',
            'is_active' => 'boolean',
        ];
    }
}

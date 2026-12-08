<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemModule extends Model
{
    protected $fillable = [
        'module_key',
        'name',
        'description',
        'category',
        'is_globally_enabled',
        'default_for_tenants',
        'config_json',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_globally_enabled' => 'boolean',
            'default_for_tenants' => 'boolean',
            'config_json' => 'array',
            'sort_order' => 'integer',
        ];
    }
}

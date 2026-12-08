<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CannedResponse extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'shortcut',
        'title',
        'body',
    ];
}

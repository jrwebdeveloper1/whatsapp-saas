<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaCache extends Model
{
    use BelongsToTenant;

    protected $table = 'media_cache';

    protected $fillable = [
        'tenant_id',
        'waba_account_id',
        'file_hash',
        'mime_type',
        'file_size',
        'meta_media_id',
        'header_handle',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function wabaAccount(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class);
    }
}

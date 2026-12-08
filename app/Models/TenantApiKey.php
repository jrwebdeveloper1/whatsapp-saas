<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TenantApiKey extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'key_prefix',
        'token_hash',
        'scopes_json',
        'rate_limit_per_minute',
        'last_used_at',
        'expires_at',
        'is_active',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'scopes_json' => 'array',
            'rate_limit_per_minute' => 'integer',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Generate a new sk_live_ token, returning [TenantApiKey, string $plainTextKey].
     *
     * @param  array<int, string>  $scopes
     * @return array{0: self, 1: string}
     */
    public static function issue(
        int $tenantId,
        string $name,
        array $scopes = ['messages:send', 'messages:read', 'templates:read', 'contacts:write'],
        int $rateLimitPerMinute = 60,
    ): array {
        $plain = 'sk_live_' . Str::random(40);

        $record = self::create([
            'tenant_id' => $tenantId,
            'name' => $name,
            'key_prefix' => substr($plain, 0, 14),
            'token_hash' => hash('sha256', $plain),
            'scopes_json' => $scopes,
            'rate_limit_per_minute' => $rateLimitPerMinute,
            'is_active' => true,
        ]);

        return [$record, $plain];
    }

    public function hasScope(string $scope): bool
    {
        $scopes = $this->scopes_json ?? [];

        return in_array('*', $scopes, true) || in_array($scope, $scopes, true);
    }
}

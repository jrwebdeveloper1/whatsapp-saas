<?php

namespace App\Models;

use App\Enums\TenantRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_super_admin',
        'current_tenant_id',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_user')
            ->withPivot(['role', 'permissions_json', 'is_default', 'joined_at'])
            ->withTimestamps();
    }

    public function currentTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'current_tenant_id');
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    public function roleForTenant(Tenant|int|null $tenant): ?TenantRole
    {
        if ($this->isSuperAdmin()) {
            return TenantRole::SuperAdmin;
        }

        if ($tenant === null) {
            return null;
        }

        $tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;
        $membership = $this->tenants()->where('tenants.id', $tenantId)->first();

        if (! $membership) {
            return null;
        }

        return TenantRole::tryFrom($membership->pivot->role);
    }

    public function belongsToTenant(Tenant|int $tenant): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;

        return $this->tenants()->where('tenants.id', $tenantId)->exists();
    }

    public function hasTenantPermission(Tenant|int $tenant, string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $role = $this->roleForTenant($tenant);
        if (in_array($role, [TenantRole::TenantOwner, TenantRole::Admin], true)) {
            return true;
        }

        $tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;
        $membership = $this->tenants()->where('tenants.id', $tenantId)->first();
        $perms = json_decode((string) ($membership?->pivot->permissions_json ?? '[]'), true) ?: [];

        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public function hasTenantRole(Tenant|int $tenant, TenantRole ...$roles): bool
    {
        $role = $this->roleForTenant($tenant);

        return $role !== null && in_array($role, $roles, true);
    }
}

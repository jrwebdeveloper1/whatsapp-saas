<?php

namespace App\Enums;

enum TenantRole: string
{
    case SuperAdmin = 'super_admin';
    case TenantOwner = 'tenant_owner';
    case Admin = 'admin';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::TenantOwner => 'Tenant Owner',
            self::Admin => 'Admin',
            self::Agent => 'Agent',
        };
    }

    public function canManageModules(): bool
    {
        return in_array($this, [self::SuperAdmin, self::TenantOwner, self::Admin], true);
    }

    public function canManageBilling(): bool
    {
        return in_array($this, [self::SuperAdmin, self::TenantOwner], true);
    }
}

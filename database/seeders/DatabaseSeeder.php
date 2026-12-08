<?php

namespace Database\Seeders;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ModuleManager;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /** @var ModuleManager $moduleManager */
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::firstOrCreate(
            ['slug' => 'acme-commerce'],
            ['name' => 'Acme Commerce', 'status' => 'active']
        );

        $nova = Tenant::firstOrCreate(
            ['slug' => 'nova-health'],
            ['name' => 'Nova Health', 'status' => 'active']
        );

        $superAdmin = User::firstOrCreate(
            ['email' => 'superadmin@saas.test'],
            [
                'name' => 'Platform Super Admin',
                'password' => 'password',
                'is_super_admin' => true,
                'current_tenant_id' => $acme->id,
            ]
        );
        $superAdmin->tenants()->syncWithoutDetaching([
            $acme->id => ['role' => TenantRole::SuperAdmin->value, 'is_default' => true, 'joined_at' => now()],
            $nova->id => ['role' => TenantRole::SuperAdmin->value, 'is_default' => false, 'joined_at' => now()],
        ]);

        $acmeOwner = User::firstOrCreate(
            ['email' => 'owner@acme.test'],
            [
                'name' => 'Elena Vance',
                'password' => 'password',
                'current_tenant_id' => $acme->id,
            ]
        );
        $acmeOwner->tenants()->syncWithoutDetaching([
            $acme->id => ['role' => TenantRole::TenantOwner->value, 'is_default' => true, 'joined_at' => now()],
        ]);

        $acmeAdmin = User::firstOrCreate(
            ['email' => 'admin@acme.test'],
            [
                'name' => 'Marcus Chen',
                'password' => 'password',
                'current_tenant_id' => $acme->id,
            ]
        );
        $acmeAdmin->tenants()->syncWithoutDetaching([
            $acme->id => ['role' => TenantRole::Admin->value, 'is_default' => true, 'joined_at' => now()],
        ]);

        $acmeAgent = User::firstOrCreate(
            ['email' => 'agent@acme.test'],
            [
                'name' => 'Sara Patel',
                'password' => 'password',
                'current_tenant_id' => $acme->id,
            ]
        );
        $acmeAgent->tenants()->syncWithoutDetaching([
            $acme->id => ['role' => TenantRole::Agent->value, 'is_default' => true, 'joined_at' => now()],
        ]);

        $novaOwner = User::firstOrCreate(
            ['email' => 'owner@nova.test'],
            [
                'name' => 'Dr. Liam Brooks',
                'password' => 'password',
                'current_tenant_id' => $nova->id,
            ]
        );
        $novaOwner->tenants()->syncWithoutDetaching([
            $nova->id => ['role' => TenantRole::TenantOwner->value, 'is_default' => true, 'joined_at' => now()],
        ]);

        // Sample per-tenant module configuration
        $moduleManager->setForTenant('white_label', $acme, true);
        $moduleManager->setForTenant('campaigns', $nova, false);
    }
}

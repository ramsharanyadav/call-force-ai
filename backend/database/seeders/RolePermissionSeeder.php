<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $names = ['admins.manage', 'audit.view', 'organizations.view', 'organizations.manage', 'organizations.export', 'agents.view', 'agents.manage', 'packages.manage', 'payments.manage', 'payments.configure', 'finance.view', 'finance.export', 'dashboard.view', 'campaigns.manage'];
        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $all = Permission::where('guard_name', 'web')->get();
        Role::findOrCreate('Super Admin', 'web')->syncPermissions($all);
        Role::findOrCreate('Finance', 'web')->syncPermissions(['organizations.view', 'organizations.export', 'agents.view', 'packages.manage', 'payments.manage', 'finance.view', 'finance.export', 'dashboard.view']);
        Role::findOrCreate('Support', 'web')->syncPermissions(['organizations.view', 'agents.view', 'agents.manage', 'campaigns.manage']);
    }
}

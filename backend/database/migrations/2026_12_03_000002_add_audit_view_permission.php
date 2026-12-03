<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    public function up(): void
    {
        $permission = Permission::findOrCreate('audit.view', 'web');
        $superAdmin = Role::query()->where('name', 'Super Admin')->where('guard_name', 'web')->first();

        if ($superAdmin && ! $superAdmin->hasPermissionTo($permission)) {
            $superAdmin->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        $permission = Permission::query()->where('name', 'audit.view')->where('guard_name', 'web')->first();
        if (! $permission) {
            return;
        }

        $permission->roles()->detach();
        $permission->users()->detach();
        $permission->delete();
    }
};

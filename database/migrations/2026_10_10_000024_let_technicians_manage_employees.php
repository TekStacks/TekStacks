<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Technicians add, edit and mark employees as left by default. Employees are never deleted, so this grants no way to
 * remove one.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('employees.manage', 'web');
        foreach (DB::table('roles')->where('name', 'Technician')->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = Permission::where('name', 'employees.manage')->first();
        if ($permission) {
            DB::table('role_has_permissions')->where('permission_id', $permission->getKey())
                ->whereIn('role_id', DB::table('roles')->where('name', 'Technician')->pluck('id'))->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Remove a lookup from lookup history: given to the built in Admin role in every company.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('lookups.remove', 'web');
        foreach (DB::table('roles')->where('name', 'Admin')->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'lookups.remove')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

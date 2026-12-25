<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Change a source's settings: given to the built in Admin role in every company.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('sources.manage', 'web');
        foreach (DB::table('roles')->whereIn('name', ['Admin'])->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'sources.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

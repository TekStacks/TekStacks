<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Add and edit links: given to the built in Admin, Manager and Technician roles in every company. Seeing links needs
 * no permission: everyone who can see the company sees them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::findOrCreate('links.manage', 'web');
        foreach (DB::table('roles')->whereIn('name', ['Admin', 'Manager', 'Technician'])->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'links.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

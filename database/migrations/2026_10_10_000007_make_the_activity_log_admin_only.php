<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The activity log is for a company's Admins: every company's Manager role loses audit.view, as new companies'
 * Manager roles no longer have it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = DB::table('permissions')->where('name', 'audit.view')->value('id');
        $managers = DB::table('roles')->where('name', 'Manager')->pluck('id');

        DB::table('role_has_permissions')->where('permission_id', $permission)->whereIn('role_id', $managers)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = DB::table('permissions')->where('name', 'audit.view')->value('id');
        foreach (DB::table('roles')->where('name', 'Manager')->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

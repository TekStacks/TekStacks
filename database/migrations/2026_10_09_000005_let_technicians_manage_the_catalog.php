<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Technicians may add makes and types (and custom fields) too. New tenants get it from App\Auth\Permissions; this
 * gives it to every existing tenant's Technician role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Role::where('name', 'Technician')->each(fn (Role $role) => $role->givePermissionTo('catalog.manage'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'Technician')->each(fn (Role $role) => $role->revokePermissionTo('catalog.manage'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

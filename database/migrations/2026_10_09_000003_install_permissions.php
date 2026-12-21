<?php

use App\Auth\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions are global; roles belong to a tenant. A permission added later gets its own migration, plus a decision
 * about which existing roles get it.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Permissions::ALL as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', Permissions::ALL)->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions are global; roles belong to a tenant. A permission added later gets its own migration, plus a decision
 * about which existing roles get it, so this list stays as it is: a fresh install gives each permission the same id
 * as one installed from the schema baseline.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'assets.view',
        'assets.create',
        'assets.assign',
        'assets.update',
        'assets.dispose',
        'assets.delete',
        'reports.view',
        'employees.view',
        'employees.manage',
        'catalog.manage',
        'tags.manage',
        'audit.view',
        'users.manage',
        'settings.manage',
        'tasks.manage',
        'docs.view',
        'docs.manage',
        'files.view',
        'files.manage',
        'changes.view',
        'changes.manage',
        'changes.approve',
        'network.view',
        'network.manage',
        'services.view',
        'services.manage',
        'checklists.view',
        'checklists.manage',
        'checklists.templates',
        'licenses.view',
        'licenses.manage',
        'secrets.view',
        'secrets.manage',
        'links.manage',
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->delete();
    }
};

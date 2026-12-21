<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The change log: changes made to a client's systems, why, by whom, and what each touched. changes.view for every
 * role, changes.manage for all but Viewer, changes.approve for Admin and Manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('changes', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('reason');
            $table->longText('description')->nullable();
            $table->text('rollback')->nullable();
            $table->string('status', 12)->default('planned'); // planned | done | rolled_back | cancelled
            $table->timestamp('planned_for')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('requested_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_by_text')->nullable();
            $table->foreignId('done_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'done_at']);
        });

        Schema::create('change_targets', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('change_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // equipment, employee, ... or account, group, acl, ...
            $table->nullableMorphs('subject'); // the record, when it is one in TekStacks
            $table->string('label'); // what it was called at the time
            $table->timestamps();
        });

        $grant = [
            'changes.view' => ['Admin', 'Manager', 'Technician', 'Viewer'],
            'changes.manage' => ['Admin', 'Manager', 'Technician'],
            'changes.approve' => ['Admin', 'Manager'],
        ];
        foreach ($grant as $name => $roles) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->getKey(), 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', ['changes.view', 'changes.manage', 'changes.approve'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('change_targets');
        Schema::dropIfExists('changes');
    }
};

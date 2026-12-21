<?php

use App\Models\ChecklistTemplate;
use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Checklists: templates per company, seeded with computer setup, onboarding and offboarding, and checklists started
 * from them per client. checklists.view for every role, checklists.manage for all but Viewer, checklists.templates
 * for Admin and Manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete(); // only for this client
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('applies_to', 10); // employee | asset
            $table->boolean('collect_equipment')->default(false);
            $table->json('steps'); // [{title, details}]
            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('checklists', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('checklist_templates')->nullOnDelete();
            $table->string('name');
            $table->nullableMorphs('subject'); // the employee or equipment
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->foreignId('started_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'completed_at', 'cancelled_at']);
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('checklist_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->text('details')->nullable();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete(); // equipment to collect
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (ChecklistTemplate::DEFAULTS as $sort => $default) {
                DB::table('checklist_templates')->insert([...$default, 'steps' => json_encode($default['steps']), 'sort' => $sort,
                    'public_id' => PublicId::generate(ChecklistTemplate::PUBLIC_ID_PREFIX), 'tenant_id' => $tenantId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $grant = [
            'checklists.view' => ['Admin', 'Manager', 'Technician', 'Viewer'],
            'checklists.manage' => ['Admin', 'Manager', 'Technician'],
            'checklists.templates' => ['Admin', 'Manager'],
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
        Permission::whereIn('name', ['checklists.view', 'checklists.manage', 'checklists.templates'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('checklist_items');
        Schema::dropIfExists('checklists');
        Schema::dropIfExists('checklist_templates');
    }
};

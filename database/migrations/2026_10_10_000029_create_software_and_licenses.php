<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Software and licenses: products, the licenses bought for them, and seats given to employees or equipment.
 * licenses.view for every role, licenses.manage for all but Viewer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('software', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('publisher', 120)->nullable();
            $table->string('category', 20)->default('other');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('licenses', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('software_id')->constrained('software')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('kind', 10)->default('user'); // user | device | site
            $table->unsignedInteger('seats')->nullable(); // null: unlimited
            $table->text('license_key')->nullable();                // encrypted
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_number', 100)->nullable();
            $table->date('purchased_on')->nullable();
            $table->string('term', 12)->nullable(); // month | year | 2_years | 3_years | perpetual
            $table->date('expires_on')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->decimal('cost', 10, 2)->nullable();
            $table->string('status', 12)->default('active'); // active | cancelled
            $table->text('notes')->nullable();
            $table->date('reminded_on')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'expires_on']);
        });

        Schema::create('license_seats', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('assigned_on');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['license_id', 'employee_id']);
            $table->unique(['license_id', 'asset_id']);
        });

        Schema::create('license_subscribers', function (Blueprint $table) {
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['license_id', 'user_id']);
        });

        $grant = [
            'licenses.view' => ['Admin', 'Manager', 'Technician', 'Viewer'],
            'licenses.manage' => ['Admin', 'Manager', 'Technician'],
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
        Permission::whereIn('name', ['licenses.view', 'licenses.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('license_subscribers');
        Schema::dropIfExists('license_seats');
        Schema::dropIfExists('licenses');
        Schema::dropIfExists('software');
    }
};

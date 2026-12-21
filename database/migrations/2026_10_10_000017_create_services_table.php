<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Services and renewals: domains, certificates, hosting and subscriptions, where each was bought and when it expires.
 * services.view for every role, services.manage for all but Viewer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('kind', 16); // domain | certificate | hosting | subscription | support | other
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('account_number', 100)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('portal_url')->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->string('term', 12)->nullable(); // month | year | 2_years | 3_years | one_time
            $table->unsignedInteger('quantity')->nullable();
            $table->date('purchased_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->string('status', 12)->default('active'); // active | cancelled
            $table->string('dns_host')->nullable(); // domains
            $table->text('hostnames')->nullable(); // certificates, one per line
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'expires_on']);
        });

        $grant = [
            'services.view' => ['Admin', 'Manager', 'Technician', 'Viewer'],
            'services.manage' => ['Admin', 'Manager', 'Technician'],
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
        Permission::whereIn('name', ['services.view', 'services.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('services');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Network documentation: VLANs, subnets and IP addresses. Subnets and addresses keep their range as packed binary (4
 * or 16 bytes) so overlap and containment are plain comparisons. network.view for every role, network.manage for all
 * but Viewer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vlans', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('name');
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'number']);
        });

        Schema::create('subnets', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('network', 50); // normalized: 10.0.5.0/24
            $table->unsignedTinyInteger('version');
            $table->unsignedTinyInteger('prefix');
            $table->binary('range_start', 16);
            $table->binary('range_end', 16);
            $table->string('name');
            $table->foreignId('vlan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 45)->nullable();
            $table->string('dns_servers')->nullable();
            $table->string('dhcp_start', 45)->nullable();
            $table->string('dhcp_end', 45)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'version', 'range_start']);
        });

        Schema::create('ip_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('subnet_id')->constrained()->cascadeOnDelete();
            $table->string('address', 45);
            $table->binary('packed', 16);
            $table->string('kind', 12)->default('static'); // static | reserved | dhcp
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('holder')->nullable();
            $table->string('hostname')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['subnet_id', 'packed']);
        });

        $grant = [
            'network.view' => ['Admin', 'Manager', 'Technician', 'Viewer'],
            'network.manage' => ['Admin', 'Manager', 'Technician'],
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
        Permission::whereIn('name', ['network.view', 'network.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('ip_addresses');
        Schema::dropIfExists('subnets');
        Schema::dropIfExists('vlans');
    }
};

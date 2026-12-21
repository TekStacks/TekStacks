<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Virtual machines on hypervisors: clusters and virtual machines are records of their own, never equipment. A host is
 * a server or storage with a hypervisor (in its specs) and may belong to a cluster; a virtual machine belongs to a
 * cluster or a standalone host and may name the host it runs on now. Addresses and license seats can be on a virtual
 * machine as they can be on equipment. Only new tables and new nullable columns: nothing existing is rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clusters', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('platform', 12); // vsphere | ahv | proxmox | hyperv | xcpng | other
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('management_url', 255)->nullable(); // vCenter, Prism, the Proxmox web UI
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'name']);
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('cluster_id')->nullable()->after('room_id')->constrained()->nullOnDelete();
        });

        Schema::create('virtual_machines', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12)->default('vm'); // vm | appliance
            $table->string('name', 120);
            $table->string('hostname', 255)->nullable();
            $table->foreignId('cluster_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('host_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('state', 16)->default('running'); // running | stopped | decommissioned
            $table->string('os', 120)->nullable(); // operating system, or an appliance's product
            $table->string('os_version', 60)->nullable();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete(); // an appliance's vendor
            $table->unsignedSmallInteger('vcpus')->nullable();
            $table->decimal('memory_gb', 8, 2)->nullable();
            $table->string('disks', 255)->nullable();
            $table->json('custom')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('decommissioned_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'state']);
            $table->index(['organization_id', 'name']);
        });

        Schema::table('ip_addresses', function (Blueprint $table) {
            $table->foreignId('virtual_machine_id')->nullable()->after('asset_id')->constrained()->nullOnDelete();
        });

        Schema::table('license_seats', function (Blueprint $table) {
            $table->foreignId('virtual_machine_id')->nullable()->after('asset_id')->constrained()->cascadeOnDelete();
            $table->unique(['license_id', 'virtual_machine_id']);
        });
    }

    public function down(): void
    {
        Schema::table('license_seats', function (Blueprint $table) {
            $table->dropUnique(['license_id', 'virtual_machine_id']);
            $table->dropConstrainedForeignId('virtual_machine_id');
        });
        Schema::table('ip_addresses', fn (Blueprint $table) => $table->dropConstrainedForeignId('virtual_machine_id'));
        Schema::dropIfExists('virtual_machines');
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('cluster_id'));
        Schema::dropIfExists('clusters');
    }
};

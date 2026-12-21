<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Published services on circuits: what each public address on a circuit fronts, NAT or direct, with its ports, so
 * "what is published on this circuit" and "which external address fronts 192.168.8.195" have answers. Addresses are
 * text: an external one sits in the circuit's IP block, an internal one is often a VPN peer in no subnet the company
 * tracks. Circuits gain cellular identifiers, a secondary circuit ID (Lumen's Local ID), a billing account number and
 * the circuit a site reaches the internet through. Only new tables and new nullable columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circuits', function (Blueprint $table) {
            $table->string('secondary_circuit_id', 255)->nullable()->after('circuit_id');
            $table->string('billing_account_number', 100)->nullable()->after('account_number');
            $table->string('line_number', 50)->nullable()->after('speed'); // cellular
            $table->string('imei', 32)->nullable()->after('line_number');
            $table->string('sim_iccid', 32)->nullable()->after('imei');
            $table->foreignId('upstream_circuit_id')->nullable()->after('subnet_id')->constrained('circuits')->nullOnDelete();
        });

        Schema::create('published_services', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('circuit_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 12); // nat | direct | vpn | gateway
            $table->string('external_address', 45)->nullable(); // in the circuit's IP block; none on DHCP cellular
            $table->string('internal_address', 255)->nullable(); // an address or host name, tracked or not
            $table->string('ports', 255)->nullable();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'external_address']);
            $table->index(['organization_id', 'internal_address']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('published_services');
        Schema::table('circuits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('upstream_circuit_id');
            $table->dropColumn(['secondary_circuit_id', 'billing_account_number', 'line_number', 'imei', 'sim_iccid']);
        });
    }
};

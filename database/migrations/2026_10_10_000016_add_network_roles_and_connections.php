<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Network documentation: a network role on equipment, and connections from one end to the other, each end a piece of
 * equipment and a port, or a circuit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('network_role', 16)->nullable()->after('location_id');
        });

        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('a_asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->string('a_port', 60)->nullable();
            $table->foreignId('a_circuit_id')->nullable()->constrained('circuits')->cascadeOnDelete();
            $table->foreignId('z_asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->string('z_port', 60)->nullable();
            $table->foreignId('z_circuit_id')->nullable()->constrained('circuits')->cascadeOnDelete();
            $table->string('cable_label', 60)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connections');
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('network_role'));
    }
};

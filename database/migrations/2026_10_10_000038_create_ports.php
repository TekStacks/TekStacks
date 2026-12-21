<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ports: a row only for a port someone described (its name, type, speed, technology, uplink, VLANs), and each
 * connection end knows its port number, so the port map can draw and edit ports in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ports', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('name', 60)->nullable();
            $table->string('kind', 12)->nullable(); // rj45 | sfp | sfp_plus | sfp28 | qsfp | fc | other
            $table->string('speed', 20)->nullable();
            $table->string('technology', 16)->nullable(); // ethernet | iscsi | fibre_channel | infiniband | sas
            $table->boolean('is_uplink')->default(false);
            $table->string('vlans', 120)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['asset_id', 'number']);
        });

        Schema::table('connections', function (Blueprint $table) {
            $table->unsignedSmallInteger('a_port_number')->nullable()->after('a_port');
            $table->unsignedSmallInteger('z_port_number')->nullable()->after('z_port');
        });
    }

    public function down(): void
    {
        Schema::table('connections', fn (Blueprint $table) => $table->dropColumn(['a_port_number', 'z_port_number']));
        Schema::dropIfExists('ports');
    }
};

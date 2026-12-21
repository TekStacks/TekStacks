<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A connection is the cable: its type, color and length, and for an end on a patch panel which side of the panel it
 * plugs into.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connections', function (Blueprint $table) {
            $table->string('a_side', 5)->nullable()->after('a_port_number');
            $table->string('z_side', 5)->nullable()->after('z_port_number');
            $table->string('cable_type', 12)->nullable()->after('cable_label');
            $table->string('cable_color', 20)->nullable()->after('cable_type');
            $table->decimal('cable_length', 7, 2)->nullable()->after('cable_color');
            $table->string('cable_length_unit', 2)->nullable()->after('cable_length');
        });
    }

    public function down(): void
    {
        Schema::table('connections', fn (Blueprint $table) => $table->dropColumn(['a_side', 'z_side', 'cable_type', 'cable_color', 'cable_length', 'cable_length_unit']));
    }
};

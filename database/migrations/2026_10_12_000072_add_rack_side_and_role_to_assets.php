<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vertical 0U equipment on a rack's rear side rails, such as a PDU (rack_side left or right, with no U), and the role
 * placed equipment plays, such as Top of Rack.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('rack_side', 5)->nullable()->after('rack_face');
            $table->string('rack_role', 20)->nullable()->after('rack_side');
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['rack_side', 'rack_role']));
    }
};

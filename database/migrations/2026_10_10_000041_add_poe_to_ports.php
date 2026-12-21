<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Power over Ethernet per port: a switch can mix PoE, PoE+ and plain ports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->string('poe', 12)->nullable()->after('speed'); // poe | poe_plus | poe_bt | passive
        });
    }

    public function down(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->dropColumn('poe');
        });
    }
};

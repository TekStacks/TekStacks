<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A device's typical power draw beside its maximum, so a rack budget can estimate equipment nobody entered a draw
 * for. The library's allocated_draw.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_models', fn (Blueprint $table) => $table->unsignedInteger('typical_draw_w')->nullable()->after('max_draw_w'));
    }

    public function down(): void
    {
        Schema::table('device_models', fn (Blueprint $table) => $table->dropColumn('typical_draw_w'));
    }
};

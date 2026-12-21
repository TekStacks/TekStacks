<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The point of a location's image the header keeps in view, as two percentages of its width and height. Null is the
 * center. New nullable columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedTinyInteger('image_focus_x')->nullable()->after('image_file_id');
            $table->unsignedTinyInteger('image_focus_y')->nullable()->after('image_focus_x');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['image_focus_x', 'image_focus_y']);
        });
    }
};

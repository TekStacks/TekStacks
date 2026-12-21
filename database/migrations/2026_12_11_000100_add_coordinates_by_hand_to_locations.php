<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks a location's coordinates as entered by hand, so the address lookup leaves them alone. A new column only;
 * every existing location's coordinates were looked up or seeded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->boolean('coordinates_by_hand')->default(false)->after('geocoded_at');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn('coordinates_by_hand');
        });
    }
};

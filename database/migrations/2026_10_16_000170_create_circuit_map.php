<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The circuit map: each location's coordinates, looked up from its address server side, and the positions people
 * dragged the map's locations to, kept per client. New columns and a new table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('country');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            // looked up; null coordinates then mean not found
            $table->timestamp('geocoded_at')->nullable()->after('longitude');
        });

        Schema::create('circuit_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->json('positions')->nullable(); // {"loc_...": {"x": 120, "y": 40}, "internet": {...}}
            $table->timestamps();

            $table->unique(['tenant_id', 'organization_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circuit_maps');
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'geocoded_at']);
        });
    }
};

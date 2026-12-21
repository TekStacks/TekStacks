<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rack elevations and switch port panels: racks per location, equipment placed in a rack by its lowest U and height,
 * and a port count on network equipment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('racks', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->unsignedTinyInteger('height_u')->default(42);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedSmallInteger('port_count')->nullable();
            $table->foreignId('rack_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rack_u')->nullable(); // the lowest U it fills
            $table->unsignedTinyInteger('rack_units')->nullable(); // how many U tall
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rack_id');
            $table->dropColumn(['port_count', 'rack_u', 'rack_units']);
        });
        Schema::dropIfExists('racks');
    }
};

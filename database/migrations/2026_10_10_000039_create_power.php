<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Power, all optional: circuits in a room, what feeds each piece of equipment (a circuit, or a UPS or PDU and its
 * outlet, A or B side), its draw, and a UPS's or PDU's capacity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('power_circuits', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('panel', 60)->nullable();
            $table->string('breaker', 20)->nullable();
            $table->unsignedSmallInteger('voltage')->nullable();
            $table->unsignedSmallInteger('amps')->nullable();
            $table->string('receptacle', 20)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('power_feeds', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete(); // what is powered
            $table->foreignId('power_circuit_id')->nullable()->constrained()->cascadeOnDelete(); // fed by a circuit
            // or by a UPS or PDU
            $table->foreignId('source_asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->string('outlet', 20)->nullable();
            $table->char('side', 1)->nullable(); // A | B
            $table->timestamps();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedInteger('power_watts')->nullable(); // what it draws
            $table->unsignedInteger('power_capacity_w')->nullable(); // a UPS's or PDU's capacity
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['power_watts', 'power_capacity_w']));
        Schema::dropIfExists('power_feeds');
        Schema::dropIfExists('power_circuits');
    }
};

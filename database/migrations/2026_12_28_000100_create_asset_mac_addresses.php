<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAC addresses on equipment: any number each, with an optional label, stored as 12 uppercase hex digits and unique
 * within a client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_mac_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->char('address', 12)->charset('ascii')->collation('ascii_bin');
            $table->string('label', 60)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'address']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_mac_addresses');
    }
};

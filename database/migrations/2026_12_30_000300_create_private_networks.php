<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Private networks, the MPLS and VPLS networks a client's circuits run into, and the one each circuit names. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('private_networks', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('kind', 12); // mpls | vpls
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::table('circuits', function (Blueprint $table) {
            $table->foreignId('private_network_id')->nullable()->after('z_asset_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('circuits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('private_network_id');
        });
        Schema::dropIfExists('private_networks');
    }
};

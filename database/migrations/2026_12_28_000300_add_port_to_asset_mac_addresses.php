<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A MAC address can be tied to one of its equipment's own ports; removing the port clears the link. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_mac_addresses', function (Blueprint $table) {
            $table->foreignId('port_id')->nullable()->after('label')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('asset_mac_addresses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('port_id');
        });
    }
};

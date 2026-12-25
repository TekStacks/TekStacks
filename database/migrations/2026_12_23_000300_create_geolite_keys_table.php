<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A company's own MaxMind GeoLite2 account, which IP lookup uses to show an address's location. One per company. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geolite_keys', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->string('account_id', 20);
            $table->text('license_key'); // encrypted
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geolite_keys');
    }
};

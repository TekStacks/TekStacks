<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oidc_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained();
            $table->string('issuer_url');
            $table->string('client_id');
            $table->text('client_secret');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oidc_settings');
    }
};

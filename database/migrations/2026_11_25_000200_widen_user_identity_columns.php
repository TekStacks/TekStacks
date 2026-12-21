<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An OIDC subject may be up to 255 characters and an issuer is a URL, where Microsoft's were 36 character ids. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('external_id')->nullable()->change();
            $table->string('identity_issuer')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('external_id', 36)->nullable()->change();
            $table->string('identity_issuer', 36)->nullable()->change();
        });
    }
};

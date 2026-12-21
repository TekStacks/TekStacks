<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The linked Microsoft account's email, shown on the Security page so a person can see which account is linked.
 * Display only: sign in always matches the account's object id (entra_oid), never this.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('entra_email')->nullable()->after('entra_tid');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('entra_email');
        });
    }
};

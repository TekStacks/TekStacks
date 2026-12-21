<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company users get session generations (sign out everywhere) for the sign in gate, and TOTP columns. TOTP is on only
 * when a secret is set and confirmed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('session_generation')->default(1)->after('remember_token');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('password'); // encrypted
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret'); // HMACs, never the codes
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'session_generation']);
        });
    }
};

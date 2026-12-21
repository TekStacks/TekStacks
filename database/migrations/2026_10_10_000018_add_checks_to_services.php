<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the daily check found for a certificate (its hostnames) or a domain (public registration data), kept beside
 * what was recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->timestamp('checked_at')->nullable()->after('notes');
            $table->date('found_expires_on')->nullable()->after('checked_at');
            $table->string('found_detail')->nullable()->after('found_expires_on');
            $table->string('check_problem')->nullable()->after('found_detail');
        });
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['checked_at', 'found_expires_on', 'found_detail', 'check_problem']));
    }
};

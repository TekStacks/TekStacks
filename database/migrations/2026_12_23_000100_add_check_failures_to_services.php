<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How many daily checks in a row have failed to read a date for a certificate or a domain, and which reminder
 * subscribers are still owed the notice that they are failing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('check_failures')->default(0)->after('check_problem');
        });
        Schema::table('service_subscribers', function (Blueprint $table) {
            $table->boolean('checks_notice_owed')->default(false)->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('service_subscribers', fn (Blueprint $table) => $table->dropColumn('checks_notice_owed'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('check_failures'));
    }
};

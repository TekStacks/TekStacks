<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A client's own Who is reminded list, users and plain addresses, which replaces the company's for its services and
 * licenses. Null means the company's list applies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->json('reminder_list')->nullable()->after('qr_settings'));
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('reminder_list'));
    }
};

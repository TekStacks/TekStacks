<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An email change someone else asked for (an Admin, or TekStacks support) waits for a link sent to the new address.
 * Who asked tells it apart from a self change, which waits for a code instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('pending_email_by', 20)->nullable()->after('pending_email_attempts'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('pending_email_by'));
    }
};

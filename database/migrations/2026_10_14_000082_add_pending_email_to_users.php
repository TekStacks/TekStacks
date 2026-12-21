<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People change their own email from the Security page: the new address gets a code, and the email changes only when
 * it is entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email')->nullable();
            $table->string('pending_email_code')->nullable();   // a hash, never the code
            $table->timestamp('pending_email_expires_at')->nullable();
            $table->unsignedTinyInteger('pending_email_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['pending_email', 'pending_email_code', 'pending_email_expires_at', 'pending_email_attempts']));
    }
};

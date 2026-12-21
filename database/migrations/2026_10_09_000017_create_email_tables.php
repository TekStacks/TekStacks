<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mail through Amazon SES: addresses that must not be mailed again, and a record of each message sent with what
 * became of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Platform wide: an address that hard bounced or complained is a problem for every account that mails it from
        // tekstacks.com.
        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique(); // lowercase
            $table->string('reason', 32); // bounce | complaint | manual
            $table->string('sub_reason', 128)->nullable(); // Permanent/General, abuse
            $table->json('payload')->nullable(); // the SES event, as received
            $table->timestamps();
        });

        Schema::create('sent_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index(); // null for platform mail such as find my sign in
            $table->string('email')->index();
            $table->string('subject')->nullable();
            $table->string('ses_message_id')->nullable()->index();
            $table->string('status', 20)->default('sent'); // sent | delivered | bounced | complained
            $table->timestamp('sent_at')->index();
            $table->timestamp('status_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_emails');
        Schema::dropIfExists('email_suppressions');
    }
};

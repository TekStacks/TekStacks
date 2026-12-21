<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Inbox: what would have been mailed to a person while the install's mail is off, kept as the full message. Its
 * own table, apart from the bell's user_notifications. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->index()->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 80);
            $table->string('subject');
            $table->json('body');
            $table->json('actions');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_messages');
    }
};

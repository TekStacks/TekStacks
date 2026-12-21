<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The one-time codes emailed as the second sign in step, owned by a company user or, with the platform admin package,
 * an admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_in_codes', function (Blueprint $table) {
            $table->id();
            $table->morphs('owner'); // an Admin, or a User
            $table->string('code_hash', 64);                      // HMAC of the code, never the code
            $table->string('sent_to'); // the address at send time
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable(); // first 255 characters
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_codes');
    }
};

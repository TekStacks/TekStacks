<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Known devices, the new sign in notice, the kill switch and the account ceiling, for company users. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('known_devices', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('label')->nullable();
            $table->string('first_ip', 45)->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'revoked_at']);
        });

        Schema::create('sign_in_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('known_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('ip', 45)->nullable();
            $table->string('browser')->nullable();
            $table->timestamp('signed_in_at');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_sign_in_suspended_at')->nullable();
            $table->string('password_sign_in_suspension_reason', 10)->nullable(); // ceiling | owner
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['password_sign_in_suspended_at', 'password_sign_in_suspension_reason']));
        Schema::dropIfExists('sign_in_alerts');
        Schema::dropIfExists('known_devices');
    }
};

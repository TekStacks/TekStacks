<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The bell's in-app notifications. Its own table rather than Laravel's notifications: that one has a uuid key, which
 * cannot be an audit subject, and no tenant column, which PurgeRows needs to remove the rows with an account. New
 * table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->index()->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};

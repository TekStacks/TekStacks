<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A site admin removes a bad library image. The row stays, hidden, so the next library update sees the same file and
 * does not bring it back; uploads are deleted outright.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_model_images', function (Blueprint $table) {
            $table->timestamp('removed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('device_model_images', fn (Blueprint $table) => $table->dropColumn('removed_at'));
    }
};

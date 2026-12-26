<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When a connection last synced, and since when a sync of it has been running, if one is. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->timestamp('last_synced_at')->nullable()->after('auto_apply');
            $table->timestamp('sync_started_at')->nullable()->after('last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->dropColumn(['last_synced_at', 'sync_started_at']);
        });
    }
};

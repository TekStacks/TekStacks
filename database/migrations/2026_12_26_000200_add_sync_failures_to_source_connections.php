<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why a connection's last sync failed, how many of its syncs in a row have failed, and whether that was told. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->text('last_error')->nullable()->after('last_attempted_at');
            $table->unsignedSmallInteger('sync_failures')->default(0)->after('last_error');
            $table->boolean('failure_notice_sent')->default(false)->after('sync_failures');
        });
    }

    public function down(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->dropColumn(['last_error', 'sync_failures', 'failure_notice_sent']);
        });
    }
};

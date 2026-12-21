<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('install_state', function (Blueprint $table) {
            $table->boolean('release_check')->default(false)->after('nightly_backup');
            $table->string('latest_version', 20)->nullable()->after('release_check');
        });
    }

    public function down(): void
    {
        Schema::table('install_state', function (Blueprint $table) {
            $table->dropColumn(['release_check', 'latest_version']);
        });
    }
};

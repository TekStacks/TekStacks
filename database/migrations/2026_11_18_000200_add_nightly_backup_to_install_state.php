<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether the nightly tekstacks:backup runs, on by default: the install's, so it lives with the install state. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('install_state', function (Blueprint $table) {
            $table->boolean('nightly_backup')->default(true)->after('version');
        });
    }

    public function down(): void
    {
        Schema::table('install_state', function (Blueprint $table) {
            $table->dropColumn('nightly_backup');
        });
    }
};

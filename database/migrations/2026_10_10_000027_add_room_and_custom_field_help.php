<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('room', 60)->nullable()->after('location_id');
        });
        Schema::table('asset_fields', function (Blueprint $table) {
            $table->string('help')->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('room'));
        Schema::table('asset_fields', fn (Blueprint $table) => $table->dropColumn('help'));
    }
};

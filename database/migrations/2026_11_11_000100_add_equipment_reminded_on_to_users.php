<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The day a person was last sent the warranty and end of life reminder, so equipment:remind sends once a day even
 * when the cache is flushed or down, the way services.reminded_on guards services:remind.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->date('equipment_reminded_on')->nullable()->after('equipment_reminders'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('equipment_reminded_on'));
    }
};

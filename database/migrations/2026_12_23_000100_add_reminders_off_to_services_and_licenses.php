<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a service or license has its renewal reminders turned off, so nobody is reminded of it. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['services', 'licenses'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('reminders_off')->default(false)->after('reminded_on');
            });
        }
    }

    public function down(): void
    {
        foreach (['services', 'licenses'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('reminders_off');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a person with incoming.review gets the daily email of waiting incoming updates. On until they turn it off on Incoming updates. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('incoming_digest')->default(true)->after('equipment_reminded_on'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('incoming_digest'));
    }
};

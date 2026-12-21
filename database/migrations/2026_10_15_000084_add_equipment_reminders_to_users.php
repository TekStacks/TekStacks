<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a person gets the warranty and end of life reminder email. Each person turns it on from the Renewals page;
 * the company's reminder setting and days still apply.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('equipment_reminders')->default(false)->after('pending_email_by'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('equipment_reminders'));
    }
};

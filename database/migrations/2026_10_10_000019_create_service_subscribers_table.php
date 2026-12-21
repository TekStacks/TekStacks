<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renewal reminders: the users reminded about each service, and the day the last reminder went out so a second run
 * sends nothing twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_subscribers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['service_id', 'user_id']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->date('reminded_on')->nullable()->after('check_problem');
        });
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('reminded_on'));
        Schema::dropIfExists('service_subscribers');
    }
};

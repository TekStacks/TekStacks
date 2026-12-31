<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The circuit a circuit replaces, when a planned one is to be installed and when a disconnected one ended. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circuits', function (Blueprint $table) {
            $table->foreignId('replaces_circuit_id')->nullable()->after('upstream_circuit_id')->constrained('circuits')->nullOnDelete();
            $table->date('planned_install_on')->nullable()->after('monthly_cost');
            $table->date('disconnected_on')->nullable()->after('installed_on');
        });
    }

    public function down(): void
    {
        Schema::table('circuits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaces_circuit_id');
            $table->dropColumn(['planned_install_on', 'disconnected_on']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who an entry's actor acted through, beside them in the activity log ("Dana Lee via their phone"). An older
 * migration that now ships in a package added it first, so where that one ran the column is here and this does
 * nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('activity_log', 'actor_via')) {
            return;
        }

        Schema::table('activity_log', function (Blueprint $table) {
            $table->string('actor_via', 120)->nullable()->after('actor_type');
        });
    }

    public function down(): void
    {
        // Leaves the column: up() may have found it already there.
    }
};

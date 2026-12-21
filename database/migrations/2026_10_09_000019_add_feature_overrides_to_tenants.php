<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company's feature overrides: a feature or limit switched on or off for this company alone, whatever the feature
 * gate would say.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tenants', 'feature_overrides')) {
            return;
        }

        Schema::table('tenants', function (Blueprint $table) {
            $table->json('feature_overrides')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        // Leaves the column: up() may have found it already there, with its values.
    }
};

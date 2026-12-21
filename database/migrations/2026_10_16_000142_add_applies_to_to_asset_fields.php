<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom fields on vendors and locations: each field says what it applies to. Every existing field is an equipment
 * field, as before. Vendors gain a place for the values; locations got theirs with their details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_fields', function (Blueprint $table) {
            $table->string('applies_to', 12)->default('equipment')->after('tenant_id'); // equipment | vendor | location
        });
        Schema::table('vendors', function (Blueprint $table) {
            $table->json('custom')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn('custom');
        });
        Schema::table('asset_fields', function (Blueprint $table) {
            $table->dropColumn('applies_to');
        });
    }
};

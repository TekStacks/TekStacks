<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Archiving a company's own types and makes. A built in one is shared, so a company hides it in its settings instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['asset_types', 'manufacturers'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->timestamp('archived_at')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['asset_types', 'manufacturers'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('archived_at'));
        }
    }
};

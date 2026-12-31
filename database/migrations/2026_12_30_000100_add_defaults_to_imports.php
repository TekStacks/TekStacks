<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The value set for each field an import file has no column for, by field, on the import and on a saved mapping. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['import_batches', 'import_mappings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('defaults')->nullable()->after('columns');
            });
        }
    }

    public function down(): void
    {
        foreach (['import_batches', 'import_mappings'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('defaults');
            });
        }
    }
};

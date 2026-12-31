<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The space a page is in. Null only for a page that is not converted from folders yet. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->foreignId('space_id')->nullable()->after('organization_id')->constrained('doc_spaces')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('space_id');
        });
    }
};

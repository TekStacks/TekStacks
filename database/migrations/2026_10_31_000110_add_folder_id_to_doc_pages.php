<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A page's folder. Null is the top level, so every existing page stays where it is. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('parent_id')->constrained('doc_folders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('folder_id');
        });
    }
};

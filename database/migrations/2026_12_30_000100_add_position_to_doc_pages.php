<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A page's place among its siblings in the page tree. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->after('sort');
        });
    }

    public function down(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};

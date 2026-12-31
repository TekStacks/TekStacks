<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a page was archived along with its space, and so comes back with it. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->boolean('archived_with_space')->default(false)->after('archived_at');
        });
    }

    public function down(): void
    {
        Schema::table('doc_pages', function (Blueprint $table) {
            $table->dropColumn('archived_with_space');
        });
    }
};

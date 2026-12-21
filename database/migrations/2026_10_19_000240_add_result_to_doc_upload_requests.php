<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a document upload filled: the placeholders resolved and unresolved and the images no placeholder named, by
 * public id. Null until the upload is done. Adds a column only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doc_upload_requests', function (Blueprint $table) {
            $table->json('result')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('doc_upload_requests', function (Blueprint $table) {
            $table->dropColumn('result');
        });
    }
};

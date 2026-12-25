<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The connection a source link came through, so two connections of one source keep their own ids; kept empty once the
 * connection is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_links', function (Blueprint $table) {
            $table->foreignId('source_connection_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->unique(['organization_id', 'source', 'record_type', 'external_id', 'source_connection_id'], 'source_links_connection_external_id_unique');
        });
        Schema::table('source_links', function (Blueprint $table) {
            $table->dropUnique('source_links_external_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('source_links', function (Blueprint $table) {
            $table->unique(['organization_id', 'source', 'record_type', 'external_id'], 'source_links_external_id_unique');
        });
        Schema::table('source_links', function (Blueprint $table) {
            $table->dropUnique('source_links_connection_external_id_unique');
            $table->dropConstrainedForeignId('source_connection_id');
        });
    }
};

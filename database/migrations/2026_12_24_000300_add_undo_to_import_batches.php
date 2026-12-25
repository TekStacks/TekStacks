<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An undo is a batch of its own: the batch it undoes, and each record it kept rather than delete, with why. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->foreignId('undoes_import_batch_id')->nullable()->after('source_connection_id')->constrained('import_batches')->nullOnDelete();
            $table->json('kept')->nullable()->after('refused');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('undoes_import_batch_id');
            $table->dropColumn('kept');
        });
    }
};

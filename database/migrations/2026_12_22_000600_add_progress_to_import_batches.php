<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a queued import stands: its client, its state, the rows read so far of its total, why it failed, its file and its column mapping. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('state', 20)->default('done')->after('started_by_user_id');
            $table->unsignedInteger('progress')->default(0)->after('state');
            $table->unsignedInteger('total')->nullable()->after('progress');
            $table->string('failure', 500)->nullable()->after('total');
            $table->string('file')->nullable()->after('failure');
            $table->json('columns')->nullable()->after('file');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn(['state', 'progress', 'total', 'failure', 'file', 'columns']);
        });
    }
};

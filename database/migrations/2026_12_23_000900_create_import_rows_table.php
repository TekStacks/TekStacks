<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each row a spreadsheet import read, with the edits and decisions made on it, kept until the import is completed or discarded. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row');
            $table->string('status', 10); // new | changed | unchanged | conflict | invalid
            $table->json('values');
            $table->text('reason')->nullable();
            $table->json('errors')->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->json('candidates')->nullable();
            $table->json('changes')->nullable();
            $table->json('proposed')->nullable();
            $table->json('flags')->nullable();
            $table->json('edits')->nullable();
            $table->json('choices')->nullable();
            $table->boolean('skipped')->default(false);
            $table->unsignedBigInteger('picked_id')->nullable();
            $table->boolean('as_new')->default(false);
            $table->timestamps();
            $table->index(['import_batch_id', 'row']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
    }
};

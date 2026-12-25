<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The field values a source proposed for a record and someone rejected, so the same values are not proposed again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rejected_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('source', 60);
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('source_record_id', 300)->nullable();
            $table->json('values');
            $table->timestamps();
            $table->index(['organization_id', 'source', 'record_type', 'record_id'], 'rejected_values_record_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rejected_values');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where each imported field of a record came from: the source, the value it wrote and when it was applied. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_origins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id');
            $table->json('fields');
            $table->timestamps();
            $table->unique(['organization_id', 'record_type', 'record_id'], 'field_origins_record_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_origins');
    }
};

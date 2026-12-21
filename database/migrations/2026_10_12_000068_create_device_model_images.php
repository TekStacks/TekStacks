<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rack face images of device catalog entries: from the NetBox library and uploaded by companies, stored on TekStacks'
 * own storage, never a company's bucket. An upload is shown in racks once three companies verify it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_model_images', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('device_model_id')->constrained()->cascadeOnDelete();
            $table->string('face', 5);
            $table->string('path', 300);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('source', 20);
            $table->string('source_sha', 64)->nullable();
            $table->foreignId('added_by_company_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['device_model_id', 'face']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_model_images');
    }
};

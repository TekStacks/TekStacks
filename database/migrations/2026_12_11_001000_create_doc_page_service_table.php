<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Documentation pages related to each service. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_page_service', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doc_page_id')->constrained()->cascadeOnDelete();
            $table->primary(['service_id', 'doc_page_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_page_service');
    }
};

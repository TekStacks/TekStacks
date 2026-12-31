<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each person's stars on documentation spaces. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_space_stars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('doc_space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['doc_space_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_space_stars');
    }
};

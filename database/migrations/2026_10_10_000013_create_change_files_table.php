<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files attached to a change as before, after or other: a switch config backed up before a firmware update, and the
 * config after it. The files themselves live in Files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('change_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->restrictOnDelete();
            $table->string('role', 10); // before | after | other
            $table->timestamps();

            $table->unique(['change_id', 'file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('change_files');
    }
};

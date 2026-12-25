<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A company's named column mapping for spreadsheets of one record type: the field each header goes to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('record_type', 60);
            $table->string('name', 100);
            $table->json('columns');
            $table->timestamps();
            $table->unique(['tenant_id', 'record_type', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_mappings');
    }
};

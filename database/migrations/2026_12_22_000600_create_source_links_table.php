<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A record's link to a source: the source's own id for it, and when the source last sent it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('source', 60);
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id');
            $table->string('external_id', 300);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'source', 'record_type', 'external_id'], 'source_links_external_id_unique');
            $table->index(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_links');
    }
};

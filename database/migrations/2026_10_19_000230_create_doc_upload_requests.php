<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentation upload requests: a person's one hour link to upload a document whose images fill the placeholders in
 * the pages it names. The row keeps only the SHA-256 of the link's secret. A request goes with its person or its
 * pages; only new tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_upload_requests', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('secret_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'completed_at', 'expires_at']);
        });

        Schema::create('doc_upload_request_pages', function (Blueprint $table) {
            $table->foreignId('doc_upload_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doc_page_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');

            $table->primary(['doc_upload_request_id', 'doc_page_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_upload_request_pages');
        Schema::dropIfExists('doc_upload_requests');
    }
};

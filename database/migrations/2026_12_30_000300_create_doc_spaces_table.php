<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Documentation spaces: sections of one client's documentation, each with a home page and a page tree. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_spaces', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->foreignId('home_page_id')->nullable()->constrained('doc_pages')->restrictOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doc_spaces');
    }
};

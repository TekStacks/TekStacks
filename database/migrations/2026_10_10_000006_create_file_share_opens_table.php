<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every open of a share link: when, from what IP and browser, and how. One link per file, with who made it and who
 * opened it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_share_opens', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('file_share_id')->constrained()->restrictOnDelete();
            $table->string('how', 12); // viewed | downloaded | raw
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');

            $table->index(['file_share_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_share_opens');
    }
};

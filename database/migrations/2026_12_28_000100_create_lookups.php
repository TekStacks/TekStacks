<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lookup history: each lookup a Resources tool ran, with its result, shared by everyone in the company. New table only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lookups', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('tool', 20); // dns, whois, mail or ip
            $table->string('target', 253);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('incomplete')->default(false);
            $table->json('result');
            $table->timestamp('created_at');

            $table->index(['tenant_id', 'tool', 'target', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lookups');
    }
};

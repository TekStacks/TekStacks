<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A company's named connection to an outside source, with the credentials it signs in with, encrypted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_connections', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('source', 60);
            $table->string('name', 100);
            $table->text('credentials');
            $table->timestamps();
            $table->unique(['tenant_id', 'source', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_connections');
    }
};

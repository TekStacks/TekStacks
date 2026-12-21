<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company's own S3 compatible storage for file uploads. One per company. Keys are encrypted with the app key; files
 * stored there keep working while the connection exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_connections', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->string('endpoint');
            $table->string('region', 50)->default('auto');
            $table->string('bucket');
            $table->string('prefix')->nullable(); // a folder inside the bucket
            $table->boolean('path_style')->default(false);
            $table->text('access_key');                         // encrypted
            $table->text('secret_key');                         // encrypted
            $table->boolean('is_enabled')->default(true); // false: new uploads go to the platform again
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_connections');
    }
};

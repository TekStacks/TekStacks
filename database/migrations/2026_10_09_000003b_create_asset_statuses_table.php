<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A tenant's own list of equipment statuses, each with a color. Three roles drive behavior and each belongs to
 * exactly one status: available (new equipment and check in), assigned (assigning), disposed (final). Any other
 * status is a plain label.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->string('color', 7)->default('#6b7280');
            $table->string('role', 20)->nullable(); // available | assigned | disposed, or null for a plain label
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
            $table->unique(['tenant_id', 'role']); // several NULLs allowed, one of each role
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_statuses');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flat lists per organization. Never deleted: archiving hides an entry from pickers while equipment and history keep
 * it.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['locations', 'departments', 'accessories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->string('name', 120);
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();

                $table->unique(['organization_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accessories');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('locations');
    }
};

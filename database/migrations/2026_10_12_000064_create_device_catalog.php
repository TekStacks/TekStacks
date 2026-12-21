<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The catalog of known devices: platform data, never owned by a company, so no tenant_id. Entries start as community
 * and are verified when three companies confirm them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_models', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->string('make', 120);
            $table->string('model', 160);
            $table->string('slug', 200)->unique();
            $table->string('match_key', 160)->index();
            $table->json('aliases')->nullable();
            $table->string('part_number', 120)->nullable();
            $table->string('type_key', 40)->nullable();
            $table->decimal('u_height', 4, 1)->nullable();
            $table->boolean('full_depth')->nullable();
            $table->string('airflow', 40)->nullable();
            $table->decimal('weight_kg', 8, 2)->nullable();
            $table->json('port_runs')->nullable();
            $table->unsignedInteger('poe_budget_w')->nullable();
            $table->unsignedInteger('max_draw_w')->nullable();
            $table->string('datasheet_url', 500)->nullable();
            $table->string('source', 20);
            $table->string('source_path', 300)->nullable();
            $table->string('source_sha', 64)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        // Every version kept, so a bad change can be rolled back and the history read.
        Schema::create('device_model_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_model_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('data');
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['device_model_id', 'version']);
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('device_model_id')->nullable()->after('model')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('device_model_id'));
        Schema::dropIfExists('device_model_versions');
        Schema::dropIfExists('device_models');
    }
};

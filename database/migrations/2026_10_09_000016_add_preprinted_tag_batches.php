<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-printed tags bought from a label vendor (a roll, or a stack of sheets), and the parts of a batch handed to
 * people: one sheet of ten to one tech, the next to another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_tag_series', function (Blueprint $table) {
            $table->string('kind', 20)->default('numbered')->after('name'); // numbered | preprinted
        });

        Schema::create('asset_tag_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_tag_series_id')->constrained('asset_tag_series')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('first_number');
            $table->unsignedBigInteger('last_number');
            $table->string('note', 100)->nullable();
            $table->timestamps();

            $table->index(['user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_tag_ranges');

        Schema::table('asset_tag_series', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};

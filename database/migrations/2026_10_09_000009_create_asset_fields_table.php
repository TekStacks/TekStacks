<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Custom fields a tenant defines for its equipment. Values live in assets.custom keyed by `key`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_type_id')->nullable()->constrained()->restrictOnDelete(); // null: every type
            $table->string('key', 60);
            $table->string('label', 100);
            $table->string('kind', 20); // text | long_text | number | date | boolean | select
            $table->json('options')->nullable(); // choices when kind is select
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('sort')->default(1000);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_fields');
    }
};

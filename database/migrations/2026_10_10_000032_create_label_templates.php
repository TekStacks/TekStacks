<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Label templates and printed tracking. When each label was last printed is kept for everyone, so unprinted labels
 * can be printed in one batch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_templates', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->decimal('width_in', 4, 2);
            $table->decimal('height_in', 4, 2);
            $table->unsignedSmallInteger('dpi')->default(300);
            $table->string('code', 10)->default('code128'); // code128 | qr | both
            $table->json('lines'); // ordered keys of LabelTemplate::LINES
            $table->string('free_text', 120)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->timestamp('label_printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('label_printed_at'));
        Schema::dropIfExists('label_templates');
    }
};

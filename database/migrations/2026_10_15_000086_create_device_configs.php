<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Config backups: copies of a network device's config, pasted or uploaded, encrypted the way the company's vault is,
 * an Admin set number kept per device (settings.config_copies, default 10). A copy can name the change it was taken
 * before or after.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('public_id', 20)->unique();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('change_id')->nullable()->constrained()->nullOnDelete();
            $table->string('change_role', 6)->nullable(); // before | after
            $table->string('note', 255)->nullable();
            $table->unsignedInteger('bytes')->default(0);
            $table->longText('ciphertext');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['asset_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_configs');
    }
};

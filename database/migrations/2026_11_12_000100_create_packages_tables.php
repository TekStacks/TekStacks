<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Installed packages' platform wide state: whether each is enabled, and the values of its settings manifest, one row
 * per setting, encrypted when the setting is sensitive. Keyed by the package's key, which never changes once
 * released. A package with no row is disabled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('package_settings', function (Blueprint $table) {
            $table->id();
            $table->string('package', 60);
            $table->string('key', 60);
            $table->text('value')->nullable();
            $table->boolean('encrypted')->default(false);
            $table->timestamps();
            $table->unique(['package', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_settings');
        Schema::dropIfExists('packages');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Asset tag series: a format, a range, and optionally the person a batch was handed to. Adds tags.manage for Admin
 * and Manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_tag_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('prefix', 30)->default('');
            $table->string('suffix', 30)->default('');
            $table->unsignedTinyInteger('padding')->default(5);
            $table->unsignedBigInteger('start_number')->default(1);
            $table->unsignedBigInteger('end_number')->nullable();
            $table->unsignedBigInteger('next_number')->default(1);
            $table->foreignId('default_for_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreign('asset_tag_series_id')->references('id')->on('asset_tag_series')->nullOnDelete();
        });

        Permission::findOrCreate('tags.manage', 'web');
        Role::whereIn('name', ['Admin', 'Manager'])->each(fn (Role $role) => $role->givePermissionTo('tags.manage'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropForeign(['asset_tag_series_id']));
        Schema::dropIfExists('asset_tag_series');
        Permission::where('name', 'tags.manage')->delete();
    }
};

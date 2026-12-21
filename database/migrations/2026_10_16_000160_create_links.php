<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links: the company's important web addresses, shared by everyone in it, by client for an MSP or with every client
 * (organization_id null). How to sign in and where the password is, never a password. The records each belongs to,
 * and each person's stars. New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('links', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete(); // null: every client
            $table->string('name', 120);
            $table->string('url', 2048);
            $table->string('category', 60)->nullable();
            $table->string('sign_in', 12)->nullable(); // sso | username | shared
            $table->string('sign_in_note', 255)->nullable(); // "Entra, blessed account"
            $table->string('username', 255)->nullable();
            // where the password is: the Vault
            $table->foreignId('secret_id')->nullable()->constrained()->nullOnDelete();
            $table->string('password_reference', 255)->nullable(); // or in words: "LastPass: Network / Cloudflare"
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id']);
        });

        Schema::create('link_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('link_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->timestamps();

            $table->unique(['link_id', 'subject_type', 'subject_id']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('link_stars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('link_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['link_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_stars');
        Schema::dropIfExists('link_subjects');
        Schema::dropIfExists('links');
    }
};

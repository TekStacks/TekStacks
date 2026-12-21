<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employees: who equipment is assigned to, most of whom never sign in. Separate from users (logins); a user who also
 * holds equipment is matched by Entra oid or email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('entra_oid', 36)->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('job_title')->nullable();
            $table->boolean('account_enabled')->default(true); // false: left the company
            $table->string('source', 10)->default('manual'); // manual | entra
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'email']);
            $table->unique(['organization_id', 'entra_oid']);
            $table->index(['organization_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};

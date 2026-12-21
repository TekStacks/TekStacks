<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users belong to a tenant. The same email can be a user in two tenants, so email is unique per tenant. Password is
 * optional because a user created through an Entra group or SCIM signs in with Entra until they set one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);

            $table->foreignId('tenant_id')->after('id')->constrained()->restrictOnDelete();
            $table->string('password')->nullable()->change();
            $table->string('entra_oid', 36)->nullable()->after('password');
            $table->string('entra_tid', 36)->nullable()->after('entra_oid');
            $table->foreignId('invited_by_user_id')->nullable()->after('entra_tid');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();

            $table->unique(['tenant_id', 'email']);
            $table->unique(['tenant_id', 'entra_oid']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->after('name')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'email']);
            $table->dropUnique(['tenant_id', 'entra_oid']);
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['entra_oid', 'entra_tid', 'invited_by_user_id', 'last_login_at', 'deactivated_at']);
            $table->string('password')->nullable(false)->change();
            $table->unique('email');
        });
    }
};

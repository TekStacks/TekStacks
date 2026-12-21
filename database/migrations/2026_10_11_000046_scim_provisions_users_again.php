<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entra's default SCIM mapping sends the mail nickname as externalId, so it gets its own column. entra_oid is only
 * ever set from a verified sign in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('scim_external_id')->nullable()->after('entra_source');
            $table->index(['tenant_id', 'scim_external_id']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'scim_external_id']);
            $table->dropColumn('scim_external_id');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('scim_external_id')->nullable()->after('entra_oid');
            $table->index(['organization_id', 'scim_external_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'scim_external_id']);
            $table->dropColumn('scim_external_id');
        });
    }
};

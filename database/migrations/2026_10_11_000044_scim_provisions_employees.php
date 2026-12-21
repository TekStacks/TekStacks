<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entra's default SCIM mapping sends the mail nickname as externalId rather than the object id, so it gets its own
 * column. Users remember whether a mapped group let them in, so leaving every mapped group can end their access.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('scim_external_id')->nullable()->after('entra_oid');
            $table->index(['organization_id', 'scim_external_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // group: created through a mapped group
            $table->string('entra_source', 8)->nullable()->after('entra_email');
        });

    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('entra_source'));
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'scim_external_id']);
            $table->dropColumn('scim_external_id');
        });
    }
};

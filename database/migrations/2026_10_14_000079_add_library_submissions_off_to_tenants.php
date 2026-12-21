<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TekStacks can stop a company submitting to the device library: by hand from the admin Companies page, or on its own
 * at the third submission turned down for abuse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('library_submissions_off_at')->nullable();
        });
        Schema::table('tenant_warnings', function (Blueprint $table) {
            $table->string('kind', 30)->default('library_abuse')->after('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_warnings', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('library_submissions_off_at'));
    }
};

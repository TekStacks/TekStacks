<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Companies add devices to the library. Who added one is kept for the admin site only, never shown to other
 * companies; an entry that looks like one already there waits in the duplicates queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            // Not tenant_id: the entry is the platform's, and deleting the company must not delete it.
            $table->foreignId('added_by_company_id')->nullable()->after('source_sha')->constrained('tenants')->nullOnDelete();
            $table->foreignId('possible_duplicate_of_id')->nullable()->after('added_by_company_id')->constrained('device_models')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('device_models', function (Blueprint $table) {
            $table->dropConstrainedForeignId('possible_duplicate_of_id');
            $table->dropConstrainedForeignId('added_by_company_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A virtual machine's recorded status instead of a power state: "Running" read as if TekStacks watched the machine.
 * Active, inactive or decommissioned, set by a person. Running becomes active, stopped inactive, decommissioned
 * stays; nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('virtual_machines', function (Blueprint $table) {
            // active | inactive | decommissioned
            $table->string('status', 16)->default('active')->after('host_asset_id');
        });
        DB::table('virtual_machines')->update(['status' => DB::raw("case state when 'stopped' then 'inactive' when 'decommissioned' then 'decommissioned' else 'active' end")]);
        Schema::table('virtual_machines', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'state']);
            $table->dropColumn('state');
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('virtual_machines', function (Blueprint $table) {
            $table->string('state', 16)->default('running')->after('host_asset_id');
        });
        DB::table('virtual_machines')->update(['state' => DB::raw("case status when 'inactive' then 'stopped' when 'decommissioned' then 'decommissioned' else 'running' end")]);
        Schema::table('virtual_machines', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn('status');
            $table->index(['organization_id', 'state']);
        });
    }
};

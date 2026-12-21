<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No owner: every Admin is equal, and billing mail goes to an address on the company that any Admin changes, so
 * nobody's details stay tied to the account after they leave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->after('name')->constrained('users')->nullOnDelete();
        });
        if (! Schema::hasColumn('tenants', 'billing_email')) {
            return;
        }
        DB::table('tenants')->whereNotNull('billing_email')->orderBy('id')->each(function ($tenant) {
            DB::table('tenants')->where('id', $tenant->id)->update(['owner_user_id' => DB::table('users')->where('tenant_id', $tenant->id)->where('email', $tenant->billing_email)->value('id')]);
        });
    }
};

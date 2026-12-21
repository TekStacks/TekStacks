<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A linked account that names no provider is Microsoft's.
        DB::table('users')->whereNotNull('external_id')->whereNull('identity_provider')->update(['identity_provider' => 'entra']);

        Schema::table('users', function (Blueprint $table) {
            $table->unique(['tenant_id', 'identity_provider', 'external_id']);
            $table->dropUnique(['tenant_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unique(['tenant_id', 'external_id']);
            $table->dropUnique(['tenant_id', 'identity_provider', 'external_id']);
        });
    }
};

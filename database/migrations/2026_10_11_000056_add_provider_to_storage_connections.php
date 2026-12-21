<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storage_connections', function (Blueprint $table) {
            $table->string('provider', 20)->default('custom')->after('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('storage_connections', function (Blueprint $table) {
            $table->dropColumn('provider');
        });
    }
};

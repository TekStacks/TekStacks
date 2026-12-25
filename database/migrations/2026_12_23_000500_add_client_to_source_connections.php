<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The client a connection's records land in, or none when someone picks one on each record. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('tenant_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The service a domain's DNS is hosted at, when it is one of the client's services, and the nameservers DNS gives it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('dns_service_id')->nullable()->after('dns_host')->constrained('services')->nullOnDelete();
            $table->text('nameservers')->nullable()->after('dns_service_id');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dns_service_id');
            $table->dropColumn('nameservers');
        });
    }
};

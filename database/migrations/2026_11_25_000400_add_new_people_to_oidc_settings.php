<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oidc_settings', function (Blueprint $table) {
            $table->json('allowed_domains')->nullable()->after('client_secret');
            $table->foreignId('default_role_id')->nullable()->after('allowed_domains')->constrained('roles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('oidc_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_role_id');
            $table->dropColumn('allowed_domains');
        });
    }
};

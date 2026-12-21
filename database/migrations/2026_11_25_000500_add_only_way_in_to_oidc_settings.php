<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oidc_settings', function (Blueprint $table) {
            $table->timestamp('tested_at')->nullable()->after('default_role_id');
            $table->boolean('only_way_in')->default(false)->after('tested_at');
        });
    }

    public function down(): void
    {
        Schema::table('oidc_settings', function (Blueprint $table) {
            $table->dropColumn(['tested_at', 'only_way_in']);
        });
    }
};

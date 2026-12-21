<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Circuit details: the company's own internal account number for it, and its IP block, a subnet of the same client. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('circuits', function (Blueprint $table) {
            $table->string('internal_account_number', 100)->nullable()->after('account_number');
            $table->foreignId('subnet_id')->nullable()->after('z_asset_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('circuits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subnet_id');
            $table->dropColumn('internal_account_number');
        });
    }
};

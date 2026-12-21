<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Share links stay copyable from the file page. The token is kept encrypted with the app key; lookups still use the
 * hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('file_shares', function (Blueprint $table) {
            $table->text('token')->nullable()->after('token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('file_shares', function (Blueprint $table) {
            $table->dropColumn('token');
        });
    }
};

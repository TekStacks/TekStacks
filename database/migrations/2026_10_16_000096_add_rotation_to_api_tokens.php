<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotating a company token: the same token gets a new secret, and the old one keeps working until previous_expires_at
 * so an integration can switch without downtime. Only hashes are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->char('previous_token_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->index()->after('token_hash');
            $table->timestamp('previous_expires_at')->nullable()->after('previous_token_hash');
            $table->timestamp('rotated_at')->nullable()->after('previous_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropIndex(['previous_token_hash']);
            $table->dropColumn(['previous_token_hash', 'previous_expires_at', 'rotated_at']);
        });
    }
};

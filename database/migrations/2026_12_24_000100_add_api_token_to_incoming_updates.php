<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The company API token that applied or rejected an incoming update, when no user did. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incoming_updates', function (Blueprint $table) {
            $table->foreignId('resolved_by_api_token_id')->nullable()->after('resolved_by_user_id')->constrained('api_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('incoming_updates', fn (Blueprint $table) => $table->dropConstrainedForeignId('resolved_by_api_token_id'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who started a checklist and who uploaded a documentation attachment, when that was a company API token rather than
 * a user: a token is not a user, so these records named nobody. Tokens are never deleted, only revoked, so the name
 * always reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checklists', function (Blueprint $table) {
            $table->foreignId('started_by_api_token_id')->nullable()->after('started_by_user_id')->constrained('api_tokens')->nullOnDelete();
        });
        Schema::table('doc_attachments', function (Blueprint $table) {
            $table->foreignId('uploaded_by_api_token_id')->nullable()->after('uploaded_by_user_id')->constrained('api_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('checklists', fn (Blueprint $table) => $table->dropConstrainedForeignId('started_by_api_token_id'));
        Schema::table('doc_attachments', fn (Blueprint $table) => $table->dropConstrainedForeignId('uploaded_by_api_token_id'));
    }
};

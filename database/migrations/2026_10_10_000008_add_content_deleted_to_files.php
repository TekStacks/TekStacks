<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a file or snippet removes its content but keeps the record: who made it, its versions and its activity
 * stay; the bytes and the code do not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->timestamp('content_deleted_at')->nullable()->after('archived_at');
            $table->foreignId('content_deleted_by_user_id')->nullable()->after('content_deleted_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('content_deleted_by_user_id');
            $table->dropColumn('content_deleted_at');
        });
    }
};

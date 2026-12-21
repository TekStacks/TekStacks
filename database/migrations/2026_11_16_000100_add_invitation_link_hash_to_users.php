<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hash of the secret in an invitee's newest copied join link. While it is set, only the link carrying that secret
 * opens the invitation, so a new link voids the one before it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('invitation_link_hash', 64)->nullable()->after('invited_by_user_id'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('invitation_link_hash'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Microsoft sign in name (UPN) of the account a user linked, kept current at each Microsoft sign in. SCIM matches
 * on it, so a user whose TekStacks email is not their work address (an Admin who signed up with a personal address,
 * then linked Microsoft) is the same person to Entra, not a second account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('entra_upn')->nullable()->after('entra_email')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('entra_upn'));
    }
};

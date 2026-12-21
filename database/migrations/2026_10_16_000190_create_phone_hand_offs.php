<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone hand offs: a person on a computer lends one task, photos of a record or one scan, to their phone through a
 * short lived link. Only the token's hash is kept, and the phone that claimed it is known by the hash of the cookie
 * it was given. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_hand_offs', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // photos | scan
            $table->string('field', 40)->nullable(); // what a scan fills: asset_tag, serial_number, search
            $table->nullableMorphs('subject'); // the record photos go to, or the equipment being edited
            $table->char('token_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('claimed_at')->nullable();
            $table->char('claim_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('claim_agent', 255)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->json('results')->nullable();
            $table->timestamps();

            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_hand_offs');
    }
};

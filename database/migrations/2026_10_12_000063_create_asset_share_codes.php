<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The code in an equipment's QR label, app.tekstacks.com/q/<code>. Deliberately no tenant or organization column and
 * no foreign key: deleting equipment, a client or a whole account leaves the row, so a printed code is never issued
 * again and simply stops resolving.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_share_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->unsignedBigInteger('asset_id')->unique();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_share_codes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom fields can apply to virtual machines: `virtual_machine` is longer than the column was. Widening only; every
 * stored value stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_fields', function (Blueprint $table) {
            // equipment | vendor | location | virtual_machine
            $table->string('applies_to', 20)->default('equipment')->change();
        });
    }

    public function down(): void
    {
        // Narrowing back would cut virtual_machine; the wider column is kept.
    }
};

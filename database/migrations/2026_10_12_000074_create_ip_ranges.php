<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Named ranges inside a subnet beyond the DHCP pool, such as printers .50 to .99. Packed like addresses so
 * containment is a string comparison.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_ranges', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('subnet_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('start_address', 45);
            $table->string('end_address', 45);
            $table->binary('start_packed', 16);
            $table->binary('end_packed', 16);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['subnet_id', 'start_packed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_ranges');
    }
};

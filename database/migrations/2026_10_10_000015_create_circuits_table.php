<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Network documentation: circuits. Each has two ends, A and Z, each a location and the equipment it lands on; an
 * internet circuit's far end is the provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circuits', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('circuit_id')->nullable(); // the provider's
            $table->string('kind', 12); // internet | mpls | p2p | dark_fiber | other
            $table->string('speed', 60)->nullable();
            $table->string('status', 12)->default('active'); // active | planned | disconnected
            $table->foreignId('a_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('a_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('z_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('z_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('support_phone', 50)->nullable();
            $table->string('account_number', 100)->nullable();
            $table->decimal('monthly_cost', 10, 2)->nullable();
            $table->date('installed_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circuits');
    }
};

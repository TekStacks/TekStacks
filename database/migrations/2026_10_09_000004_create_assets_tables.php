<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Equipment. Types and makes with a null tenant_id are the built in lists every tenant sees; a tenant's own additions
 * carry its tenant_id and nobody else sees them.
 */
return new class extends Migration
{
    private const TYPES = [
        'laptop' => 'Laptop', 'desktop' => 'Desktop', 'workstation' => 'Workstation', 'server' => 'Server',
        'phone' => 'Phone', 'tablet' => 'Tablet', 'monitor' => 'Monitor', 'dock' => 'Dock',
        'printer' => 'Printer', 'network' => 'Network device', 'other' => 'Other',
    ];

    private const MAKES = [
        'Apple', 'Dell', 'HP', 'Lenovo', 'Microsoft', 'Samsung', 'Asus', 'Acer', 'Cisco', 'Ubiquiti',
        'Brother', 'Canon', 'Epson', 'Logitech', 'Other',
    ];

    public function up(): void
    {
        Schema::create('asset_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('key', 40)->nullable(); // built in types only: decides the per type fields
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort')->default(1000);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('key', 40)->nullable(); // built in makes only: decides the maker's own identifiers
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('manufacturer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('model')->nullable();
            $table->string('name')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('asset_tag', 100)->nullable();
            $table->foreignId('asset_tag_series_id')->nullable();
            $table->foreignId('status_id')->constrained('asset_statuses')->restrictOnDelete();
            $table->string('status', 20)->default('in_stock'); // the role of status_id, kept in step by the model
            $table->string('condition', 20)->nullable();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('purchased_at')->nullable();
            $table->decimal('purchase_price', 12, 2)->nullable();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('warranty_contract_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_number')->nullable();
            $table->date('warranty_expires_at')->nullable();
            $table->json('specs')->nullable();
            $table->json('identifiers')->nullable(); // the maker's own: Lenovo MT and MTM, HP product number
            $table->json('custom')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('disposed_at')->nullable();
            $table->string('disposal_method', 20)->nullable();
            $table->string('disposal_reference')->nullable();
            $table->timestamp('data_sanitized_at')->nullable();
            $table->string('data_sanitization_method')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'asset_tag']); // several NULLs are allowed
            $table->index(['tenant_id', 'serial_number']);
            $table->index(['tenant_id', 'asset_tag']);
            $table->index(['organization_id', 'status']);
        });

        $now = now();
        $sort = 0;

        DB::table('asset_types')->insert(collect(self::TYPES)->map(fn ($name, $key) => [
            'key' => $key, 'name' => $name, 'sort' => $sort += 10, 'created_at' => $now, 'updated_at' => $now,
        ])->values()->all());

        DB::table('manufacturers')->insert(collect(self::MAKES)->map(fn ($name) => [
            'key' => strtolower($name), 'name' => $name, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
        Schema::dropIfExists('manufacturers');
        Schema::dropIfExists('asset_types');
    }
};

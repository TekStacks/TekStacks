<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('provides')->nullable()->after('name');
            $table->text('address')->nullable()->after('website');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('disposal_vendor_id')->nullable()->after('disposal_reference')->constrained('vendors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('disposal_vendor_id'));
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn(['provides', 'address']));
    }
};

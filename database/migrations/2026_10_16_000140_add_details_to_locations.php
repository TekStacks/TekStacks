<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('address_line1')->nullable()->after('name');
            $table->string('address_line2')->nullable()->after('address_line1');
            $table->string('city', 120)->nullable()->after('address_line2');
            $table->string('region', 120)->nullable()->after('city');
            $table->string('postal_code', 20)->nullable()->after('region');
            $table->string('country', 120)->nullable()->after('postal_code');
            $table->string('phone', 50)->nullable()->after('country');
            $table->string('fax', 50)->nullable()->after('phone');
            $table->foreignId('manager_employee_id')->nullable()->after('fax')->constrained('employees')->nullOnDelete();
            $table->text('notes')->nullable()->after('manager_employee_id');
            $table->json('custom')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_employee_id');
            $table->dropColumn(['address_line1', 'address_line2', 'city', 'region', 'postal_code', 'country', 'phone', 'fax', 'notes', 'custom']);
        });
    }
};

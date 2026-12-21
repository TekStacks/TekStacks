<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A department for equipment nobody holds (a copier, a kiosk), loaners, and the date a loan is due back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            // Used only while nobody holds it; held equipment shows its holder's department.
            $table->foreignId('department_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
            $table->boolean('is_loaner')->default(false)->after('department_id');
        });

        Schema::table('asset_custody', function (Blueprint $table) {
            // a loan, as a day in the company's time zone
            $table->date('due_back_on')->nullable()->after('accessories_missing');
        });
    }

    public function down(): void
    {
        Schema::table('asset_custody', function (Blueprint $table) {
            $table->dropColumn('due_back_on');
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn('is_loaner');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The last day a loan reminder went out for a holding, so each is sent once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_custody', function (Blueprint $table) {
            $table->date('loan_reminded_on')->nullable()->after('due_back_on');
        });
    }

    public function down(): void
    {
        Schema::table('asset_custody', function (Blueprint $table) {
            $table->dropColumn('loan_reminded_on');
        });
    }
};

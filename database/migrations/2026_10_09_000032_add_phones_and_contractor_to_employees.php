<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('phone', 40)->nullable()->after('job_title');
            $table->string('mobile', 40)->nullable()->after('phone');
            $table->string('extension', 20)->nullable()->after('mobile');
            $table->boolean('is_contractor')->default(false)->after('extension');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['phone', 'mobile', 'extension', 'is_contractor']);
        });
    }
};

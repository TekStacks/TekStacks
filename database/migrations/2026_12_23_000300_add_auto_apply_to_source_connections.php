<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether what a connection sends is applied as it arrives, off to start. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->boolean('auto_apply')->default(false)->after('credentials');
        });
    }

    public function down(): void
    {
        Schema::table('source_connections', function (Blueprint $table) {
            $table->dropColumn('auto_apply');
        });
    }
};

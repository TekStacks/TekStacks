<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The source's own id for the record an incoming update proposes, linked to the record when it is applied. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incoming_updates', function (Blueprint $table) {
            $table->string('source_record_id', 300)->nullable()->after('record_id');
        });
    }

    public function down(): void
    {
        Schema::table('incoming_updates', function (Blueprint $table) {
            $table->dropColumn('source_record_id');
        });
    }
};

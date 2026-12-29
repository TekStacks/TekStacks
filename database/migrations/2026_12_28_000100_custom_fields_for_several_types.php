<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Equipment custom fields for any number of equipment types, none meaning every type. Each field keeps the one type it
 * had as its only one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_field_asset_type', function (Blueprint $table) {
            $table->foreignId('asset_field_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_type_id')->constrained()->restrictOnDelete();
            $table->primary(['asset_field_id', 'asset_type_id']);
        });

        DB::table('asset_field_asset_type')->insertUsing(['asset_field_id', 'asset_type_id'],
            DB::table('asset_fields')->whereNotNull('asset_type_id')->select('id', 'asset_type_id'));

        Schema::table('asset_fields', fn (Blueprint $table) => $table->dropConstrainedForeignId('asset_type_id'));
    }

    public function down(): void
    {
        Schema::table('asset_fields', fn (Blueprint $table) => $table->foreignId('asset_type_id')->nullable()->after('tenant_id')->constrained()->restrictOnDelete());

        foreach (DB::table('asset_field_asset_type')->orderBy('asset_type_id')->get() as $row) {
            DB::table('asset_fields')->where('id', $row->asset_field_id)->whereNull('asset_type_id')->update(['asset_type_id' => $row->asset_type_id]);
        }

        Schema::dropIfExists('asset_field_asset_type');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VLANs and subnets at any number of locations, none meaning every location. Each keeps its one location as its only
 * one; a subnet on a VLAN is where its VLAN is, so it keeps none of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_vlan', function (Blueprint $table) {
            $table->foreignId('vlan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['vlan_id', 'location_id']);
        });
        Schema::create('location_subnet', function (Blueprint $table) {
            $table->foreignId('subnet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['subnet_id', 'location_id']);
        });

        DB::table('location_vlan')->insertUsing(['vlan_id', 'location_id'],
            DB::table('vlans')->whereNotNull('location_id')->select('id', 'location_id'));
        DB::table('location_subnet')->insertUsing(['subnet_id', 'location_id'],
            DB::table('subnets')->whereNotNull('location_id')->whereNull('vlan_id')->select('id', 'location_id'));

        Schema::table('vlans', fn (Blueprint $table) => $table->dropConstrainedForeignId('location_id'));
        Schema::table('subnets', fn (Blueprint $table) => $table->dropConstrainedForeignId('location_id'));
    }

    public function down(): void
    {
        Schema::table('vlans', fn (Blueprint $table) => $table->foreignId('location_id')->nullable()->after('name')->constrained()->nullOnDelete());
        Schema::table('subnets', fn (Blueprint $table) => $table->foreignId('location_id')->nullable()->after('vlan_id')->constrained()->nullOnDelete());

        foreach (DB::table('location_vlan')->orderBy('location_id')->get() as $row) {
            DB::table('vlans')->where('id', $row->vlan_id)->whereNull('location_id')->update(['location_id' => $row->location_id]);
        }
        foreach (DB::table('location_subnet')->orderBy('location_id')->get() as $row) {
            DB::table('subnets')->where('id', $row->subnet_id)->whereNull('location_id')->update(['location_id' => $row->location_id]);
        }
        foreach (DB::table('vlans')->whereNotNull('location_id')->get(['id', 'location_id']) as $vlan) {
            DB::table('subnets')->where('vlan_id', $vlan->id)->update(['location_id' => $vlan->location_id]);
        }

        Schema::dropIfExists('location_subnet');
        Schema::dropIfExists('location_vlan');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trunking and link aggregation on ports: a mode, an untagged or native VLAN and tagged VLANs from the VLAN records,
 * and link aggregation groups per device. The old free text VLANs field moves into the port's note, so nothing typed
 * is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lags', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('protocol', 12)->default('lacp'); // lacp | static
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('ports', function (Blueprint $table) {
            $table->string('mode', 8)->nullable()->after('is_uplink'); // access | trunk | hybrid
            $table->foreignId('native_vlan_id')->nullable()->after('mode')->constrained('vlans')->nullOnDelete();
            $table->boolean('tagged_all')->default(false)->after('native_vlan_id');
            $table->foreignId('lag_id')->nullable()->after('tagged_all')->constrained('lags')->nullOnDelete();
        });

        Schema::create('port_vlan', function (Blueprint $table) {
            $table->foreignId('port_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vlan_id')->constrained()->cascadeOnDelete();
            $table->primary(['port_id', 'vlan_id']);
        });

        DB::table('ports')->whereNotNull('vlans')->where('vlans', '!=', '')->orderBy('id')->each(function ($port) {
            $note = trim(collect([$port->note, 'VLANs: '.$port->vlans])->filter()->join('; '));
            DB::table('ports')->where('id', $port->id)->update(['note' => mb_substr($note, 0, 255)]);
        });

        Schema::table('ports', function (Blueprint $table) {
            $table->dropColumn('vlans');
        });
    }

    public function down(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->string('vlans', 120)->nullable()->after('is_uplink');
            $table->dropConstrainedForeignId('lag_id');
            $table->dropConstrainedForeignId('native_vlan_id');
            $table->dropColumn(['mode', 'tagged_all']);
        });
        Schema::dropIfExists('port_vlan');
        Schema::dropIfExists('lags');
    }
};

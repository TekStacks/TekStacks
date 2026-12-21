<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Network roles become types: a switch is a Switch, not a Network device with the role switch, so the type list says
 * what things are and the device library maps onto it. Each piece of equipment with a role takes the matching type;
 * "Other network device" stays a Network device. Then the role column goes.
 */
return new class extends Migration
{
    private const TYPES = ['switch' => 'Switch', 'router' => 'Router', 'firewall' => 'Firewall', 'access_point' => 'Wireless access point',
        'storage' => 'Storage', 'ups' => 'UPS', 'pdu' => 'PDU', 'patch_panel' => 'Patch panel', 'console_server' => 'Console server'];

    public function up(): void
    {
        foreach (self::TYPES as $key => $name) {
            if (! DB::table('asset_types')->whereNull('tenant_id')->where('key', $key)->exists()) {
                DB::table('asset_types')->insert(['tenant_id' => null, 'key' => $key, 'name' => $name, 'sort' => 10,
                    'public_id' => PublicId::generate('typ'), 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $typeIds = DB::table('asset_types')->whereNull('tenant_id')->pluck('id', 'key');
        foreach (DB::table('assets')->whereNotNull('network_role')->where('network_role', '!=', 'other')->select('network_role')->distinct()->pluck('network_role') as $role) {
            if (isset($typeIds[$role])) {
                DB::table('assets')->where('network_role', $role)->update(['asset_type_id' => $typeIds[$role]]);
            }
        }

        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('network_role'));
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->string('network_role', 20)->nullable()->after('rack_depth'));
    }
};

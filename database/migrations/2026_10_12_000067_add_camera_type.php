<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A built-in Camera type with its own details, details on device catalog entries so a match can fill them, and a
 * cleanup of the library's placeholder rack sizes: NetBox requires a height and a depth flag, so library devices that
 * never go in a rack carry placeholder sizes of 0U or 1U and "not full depth". Adds a row only where none exists, and
 * changes no company's data.
 */
return new class extends Migration
{
    /** Makers whose library devices are cameras; their untyped entries become cameras. */
    private const CAMERA_MAKERS = ['360 Vision Technology', 'Dahua', 'Hikvision', 'HiLook', 'Uniview', 'Vivotek', 'i-PRO', 'LILIN', 'TVT Digital',
        'Kedacom', 'Arecont Vision', 'Axis', 'Hanwha', 'Hanwha Vision', 'Hanwha Techwin', 'Avigilon', 'Mobotix', 'Milesight', 'Reolink', 'Amcrest', 'Lorex'];

    public function up(): void
    {
        if (! DB::table('asset_types')->whereNull('tenant_id')->where('key', 'camera')->exists()) {
            DB::table('asset_types')->insert(['tenant_id' => null, 'key' => 'camera', 'name' => 'Camera', 'sort' => 10,
                'public_id' => PublicId::generate('typ'), 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('device_models', function (Blueprint $table) {
            $table->json('specs')->nullable()->after('max_draw_w');
        });

        DB::table('device_models')->whereNull('type_key')->where('source', 'library')->whereIn('make', self::CAMERA_MAKERS)->update(['type_key' => 'camera']);
        DB::table('device_models')->where('type_key', 'camera')->where('source', 'library')->update(['u_height' => null, 'full_depth' => null]);
        DB::table('device_models')->where('source', 'library')->where(fn ($q) => $q->whereNull('u_height')->orWhere('u_height', 0))->update(['u_height' => null, 'full_depth' => null]);
    }

    public function down(): void
    {
        Schema::table('device_models', fn (Blueprint $table) => $table->dropColumn('specs'));
    }
};

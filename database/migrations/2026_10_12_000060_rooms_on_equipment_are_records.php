<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An equipment's room becomes a room record at its location instead of free text. Each distinct room name at a
 * location becomes one room, shared with the network pages' rooms. A room typed on equipment with no location has
 * nowhere to live, so it is kept in the equipment's notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
        });

        $now = now();
        DB::table('assets')->whereNotNull('room')->where('room', '!=', '')->orderBy('id')
            ->each(function (object $asset) use ($now) {
                $name = trim($asset->room);
                if ($asset->location_id === null) {
                    DB::table('assets')->where('id', $asset->id)->update(['notes' => trim(($asset->notes ? $asset->notes."\n" : '')."Room: {$name}")]);

                    return;
                }

                $room = DB::table('rooms')->where('tenant_id', $asset->tenant_id)->where('organization_id', $asset->organization_id)
                    ->where('location_id', $asset->location_id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id')
                    ?? DB::table('rooms')->insertGetId(['public_id' => PublicId::generate('rom'), 'tenant_id' => $asset->tenant_id,
                        'organization_id' => $asset->organization_id, 'location_id' => $asset->location_id, 'name' => mb_substr($name, 0, 120),
                        'created_at' => $now, 'updated_at' => $now]);

                DB::table('assets')->where('id', $asset->id)->update(['room_id' => $room]);
            });

        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('room');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('room', 60)->nullable()->after('location_id');
        });
        DB::table('assets')->whereNotNull('room_id')->update(['room' => DB::raw('(SELECT name FROM rooms WHERE rooms.id = assets.room_id)')]);
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_id');
        });
    }
};

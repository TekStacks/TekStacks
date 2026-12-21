<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->nullable()->after('id');
        });
        foreach (DB::table('roles')->whereNull('public_id')->pluck('id') as $id) {
            DB::table('roles')->where('id', $id)->update(['public_id' => PublicId::generate('rol')]);
        }
        Schema::table('roles', function (Blueprint $t) {
            $t->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->nullable(false)->change();
            $t->unique('public_id');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->dropUnique('roles_public_id_unique');
            $t->dropColumn('public_id');
        });
    }
};

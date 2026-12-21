<?php

use App\Network\Cidr;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Whether a subnet sits inside a private or reserved range, worked out from its network and filled for every subnet. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subnets', function (Blueprint $table) {
            $table->boolean('is_private')->default(false)->after('prefix');
        });

        DB::table('subnets')->orderBy('id')->each(function (object $subnet) {
            DB::table('subnets')->where('id', $subnet->id)->update(['is_private' => Cidr::parse($subnet->network)->isPrivate()]);
        });
    }

    public function down(): void
    {
        Schema::table('subnets', function (Blueprint $table) {
            $table->dropColumn('is_private');
        });
    }
};

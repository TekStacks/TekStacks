<?php

use App\Support\PublicId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An opaque public_id on every model a person can address, so no integer key reaches a URL, a page or a Livewire
 * snapshot. Binary collation: the ids are mixed case, and a case insensitive index would treat aB3 and Ab3 as the
 * same id.
 */
return new class extends Migration
{
    /** @var array<string, string> table => prefix, matching each model's PUBLIC_ID_PREFIX */
    private const TABLES = [
        'tenants' => 'ten',
        'users' => 'usr',
        'organizations' => 'org',
        'assets' => 'ast',
        'employees' => 'emp',
        'locations' => 'loc',
        'departments' => 'dep',
        'accessories' => 'acc',
        'asset_statuses' => 'sts',
        'asset_types' => 'typ',
        'manufacturers' => 'mfr',
        'vendors' => 'ven',
        'warranty_contracts' => 'wct',
        'asset_tag_series' => 'tgs',
        'asset_fields' => 'fld',
        'activity_log' => 'act',
        'email_suppressions' => 'sup',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $prefix) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->nullable()->after('id');
            });

            foreach (DB::table($table)->whereNull('public_id')->pluck('id') as $id) {
                DB::table($table)->where('id', $id)->update(['public_id' => PublicId::generate($prefix)]);
            }

            Schema::table($table, function (Blueprint $t) {
                $t->string('public_id', 14)->charset('ascii')->collation('ascii_bin')->nullable(false)->change();
                $t->unique('public_id');
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique($table.'_public_id_unique');
                $t->dropColumn('public_id');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A location holds any number of labeled phone and fax numbers instead of one main phone and one fax: a `phones` list
 * of {label, number, kind}, kind phone or fax. Each location's phone becomes a phone labeled Main and its fax a fax
 * labeled Fax, then the two columns are dropped. Numbers parked in notes stay there; nothing parses them.
 *
 * Going down restores phone and fax from the first entry of each kind. Any other numbers are lost on the way down.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->json('phones')->nullable()->after('country');
        });

        foreach (DB::table('locations')->orderBy('id')->get(['id', 'phone', 'fax']) as $location) {
            $phones = $this->phonesFor($location);
            if ($phones !== null) {
                DB::table('locations')->where('id', $location->id)->update(['phones' => json_encode($phones)]);
            }
        }

        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['phone', 'fax']);
        });
    }

    /**
     * @return list<array{label: string, number: string, kind: string}>|null
     */
    public function phonesFor(object $location): ?array
    {
        $phones = array_values(array_filter([
            filled(trim((string) ($location->phone ?? ''))) ? ['label' => 'Main', 'number' => trim($location->phone), 'kind' => 'phone'] : null,
            filled(trim((string) ($location->fax ?? ''))) ? ['label' => 'Fax', 'number' => trim($location->fax), 'kind' => 'fax'] : null,
        ]));

        return $phones === [] ? null : $phones;
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('phone', 50)->nullable()->after('country');
            $table->string('fax', 50)->nullable()->after('phone');
        });

        foreach (DB::table('locations')->whereNotNull('phones')->orderBy('id')->get(['id', 'phones']) as $location) {
            $phones = collect(json_decode((string) $location->phones, true) ?: []);
            DB::table('locations')->where('id', $location->id)->update([
                'phone' => $phones->firstWhere('kind', 'phone')['number'] ?? null,
                'fax' => $phones->firstWhere('kind', 'fax')['number'] ?? null,
            ]);
        }

        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn('phones');
        });
    }
};

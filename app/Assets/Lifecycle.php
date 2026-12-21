<?php

namespace App\Assets;

use App\Models\Asset;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * End of life: purchase date plus the lifetime the tenant set for the type.
 * Calculated, never stored, so changing a lifetime moves every date at once,
 * unless an item has its own end_of_life_on, which wins.
 */
class Lifecycle
{
    public const DEFAULT_WARNING_MONTHS = 6;

    /** Typical refresh cycles for the built in types, in years, offered until a company sets its own. */
    public const SUGGESTED_YEARS = [
        'laptop' => 4, 'desktop' => 5, 'workstation' => 5, 'server' => 6, 'phone' => 3, 'tablet' => 3,
        'monitor' => 6, 'dock' => 5, 'printer' => 6, 'network' => 7,
    ];

    /** @return array<int, int> built in asset_type_id => years */
    public static function suggestedYears(): array
    {
        return DB::table('asset_types')->whereNull('tenant_id')->whereIn('key', array_keys(self::SUGGESTED_YEARS))->pluck('id', 'key')
            ->mapWithKeys(fn ($id, $key) => [(int) $id => self::SUGGESTED_YEARS[$key]])->all();
    }

    public function __construct(private readonly Tenant $tenant) {}

    /** @return array<int, int> asset_type_id => years */
    public function years(): array
    {
        return collect($this->tenant->settings['lifecycle_years'] ?? [])
            ->map(fn ($years) => (int) $years)->filter(fn (int $years) => $years > 0)
            ->mapWithKeys(fn (int $years, $typeId) => [(int) $typeId => $years])->all();
    }

    public function warningMonths(): int
    {
        return max(0, (int) ($this->tenant->settings['lifecycle_warning_months'] ?? self::DEFAULT_WARNING_MONTHS));
    }

    public function endOfLife(Asset $asset): ?Carbon
    {
        return $asset->end_of_life_on?->copy() ?? $this->computed($asset->asset_type_id, $asset->purchased_at);
    }

    /** Purchase date plus the type's lifetime, ignoring any date set on the item. */
    public function computed(mixed $typeId, mixed $purchasedAt): ?Carbon
    {
        $years = $this->years()[(int) $typeId] ?? null;

        return $years && filled($purchasedAt) ? Carbon::parse($purchasedAt)->addYears($years) : null;
    }

    /**
     * The SQL for an asset's end of life date, or null when there is none.
     * The years are integers from the tenant's settings, cast before they
     * reach the SQL.
     */
    public function endOfLifeSql(): string
    {
        $cases = collect($this->years())
            ->map(fn (int $years, int $typeId) => 'WHEN '.(int) $typeId.' THEN DATE_ADD(assets.purchased_at, INTERVAL '.(int) $years.' YEAR)')
            ->join(' ');

        return $cases === '' ? 'assets.end_of_life_on' : "COALESCE(assets.end_of_life_on, CASE assets.asset_type_id {$cases} END)";
    }

    /** Active equipment past end of life or within the warning window, soonest first. */
    public function approaching(Builder $query): Builder
    {
        $sql = $this->endOfLifeSql();

        return $query->select('assets.*')->selectRaw("{$sql} AS end_of_life")
            ->active()
            ->whereRaw("{$sql} IS NOT NULL")
            ->whereRaw("{$sql} <= ?", [now()->addMonths($this->warningMonths())->toDateString()])
            ->orderByRaw($sql);
    }

    /** Active equipment of a tracked type that has no purchase date, so no end of life. */
    public function missingPurchaseDate(Builder $query): Builder
    {
        return $query->active()->whereNull('purchased_at')->whereNull('end_of_life_on')->whereIn('asset_type_id', array_keys($this->years()));
    }
}

<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\DeviceModel;
use App\Models\PowerCircuit;
use App\Models\PowerFeed;
use App\Models\Rack;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Support\Collection;

/**
 * A rack's power budget: what the equipment in it draws, against the circuits feeding its PDUs and UPSes. With A and B
 * feeds the budget is the smaller side, since either side has to carry the whole rack when the other fails.
 */
final class RackPower
{
    /**
     * @return array{draw: int, estimated: int, unknown: int, circuits: Collection<int, array{circuit: PowerCircuit, side: ?string, capacity: ?int}>, capacity: ?int, redundant: bool, percent: ?int}
     */
    public static function for(Rack $rack): array
    {
        $assets = Asset::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('rack_id', $rack->getKey())->whereNull('disposed_at')->get(['id', 'power_watts', 'device_model_id']);
        // Without a draw entered, the device library's typical draw stands in, counted as an estimate.
        $typical = DeviceModel::whereIn('id', $assets->whereNull('power_watts')->pluck('device_model_id')->filter())->pluck('typical_draw_w', 'id');
        $estimated = $assets->whereNull('power_watts')->filter(fn (Asset $a) => $a->device_model_id && ($typical[$a->device_model_id] ?? 0) > 0);
        $draw = (int) $assets->sum('power_watts') + (int) $estimated->sum(fn (Asset $a) => $typical[$a->device_model_id]);
        $unknown = $assets->whereNull('power_watts')->count() - $estimated->count();

        $circuits = PowerFeed::whereIn('asset_id', $assets->modelKeys())->whereNotNull('power_circuit_id')->with('circuit')->get()
            ->unique(fn (PowerFeed $feed) => $feed->power_circuit_id.'|'.$feed->side)
            ->map(fn (PowerFeed $feed) => ['circuit' => $feed->circuit, 'side' => $feed->side, 'capacity' => $feed->circuit?->capacityWatts()])
            ->filter(fn (array $c) => $c['circuit'] !== null)->values();

        $sides = $circuits->groupBy(fn (array $c) => $c['side'] ?? '');
        $redundant = $sides->has('A') && $sides->has('B');
        $known = fn (Collection $list) => $list->contains(fn ($c) => $c['capacity'] === null) ? null : (int) $list->sum('capacity');
        $capacity = $circuits->isEmpty() ? null : ($redundant
            ? (($a = $known($sides['A'])) === null || ($b = $known($sides['B'])) === null ? null : min($a, $b))
            : $known($circuits));

        return [
            'draw' => $draw,
            'estimated' => $estimated->count(),
            'unknown' => $unknown,
            'circuits' => $circuits,
            'capacity' => $capacity,
            'redundant' => $redundant,
            'percent' => $capacity ? (int) round($draw / $capacity * 100) : null,
        ];
    }
}

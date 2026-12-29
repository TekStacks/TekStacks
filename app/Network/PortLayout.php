<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\AssetMacAddress;
use App\Models\Port;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Lays out a device's ports from runs of the same type, speed and PoE (24 RJ45 at 1G with PoE+, then 4 SFP+): the port
 * map's Set up ports and a device catalog entry both use it. A plain gigabit RJ45 port needs no row; ports past the end
 * that nobody described and no MAC address is tied to are removed; the rest stay.
 */
class PortLayout
{
    /** @param  list<array{count: int|string, kind?: ?string, speed?: ?string, poe?: ?string}>  $runs */
    public function apply(Asset $asset, array $runs): int
    {
        $plan = [];
        foreach ($runs as $run) {
            $kind = ($run['kind'] ?? null) ?: 'rj45';
            $speed = filled($run['speed'] ?? null) && $run['speed'] !== (Port::DEFAULT_SPEEDS[$kind] ?? null) ? $run['speed'] : null;
            for ($i = 0; $i < (int) ($run['count'] ?? 0); $i++) {
                $plan[] = ['kind' => $kind === 'rj45' ? null : $kind, 'speed' => $speed, 'poe' => ($run['poe'] ?? null) ?: null];
            }
        }
        $count = count($plan);
        if ($count < 1 || $count > 512) {
            throw new InvalidArgumentException('Enter between 1 and 512 ports');
        }

        DB::transaction(function () use ($asset, $plan, $count) {
            $asset->forceFill(['port_count' => $count])->save();
            foreach ($plan as $i => $fields) {
                $port = $asset->ports()->firstOrNew(['number' => $i + 1]);
                if (! $port->exists && array_filter($fields) === []) {
                    continue;
                }
                $port->fill($fields)->save();
            }
            $asset->ports()->where('number', '>', $count)->whereNull('name')->whereNull('note')->whereNull('mode')->whereNull('native_vlan_id')->whereNull('lag_id')
                ->whereNotIn('id', AssetMacAddress::withoutGlobalScope(OrganizationScope::class)->whereNotNull('port_id')->select('port_id'))->get()->each->delete();
        });

        return $count;
    }
}

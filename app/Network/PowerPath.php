<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\PowerCircuit;
use App\Models\PowerFeed;
use App\Models\Room;

/**
 * A room's power drawn from circuit to UPS to PDU to equipment, with each node's load: its own draw plus everything it
 * feeds, against its capacity where one is recorded. A device fed twice (A and B) appears under both, and its draw
 * counts once on each side, as a worst case.
 */
final class PowerPath
{
    /** @return list<array{circuit: PowerCircuit, load: int, capacity: ?int, children: list<array>}> */
    public static function forRoom(Room $room): array
    {
        return PowerCircuit::where('room_id', $room->getKey())->orderBy('name')->get()->map(function (PowerCircuit $circuit) {
            $children = PowerFeed::where('power_circuit_id', $circuit->getKey())->with('asset.manufacturer')->get()
                ->map(fn (PowerFeed $feed) => self::node($feed, []))->all();

            return ['circuit' => $circuit, 'load' => array_sum(array_column($children, 'load')), 'capacity' => $circuit->capacityWatts(), 'children' => $children];
        })->all();
    }

    /**
     * @param  list<int>  $seen  @return array{feed: PowerFeed, asset: Asset, load: int, capacity: ?int, children:
     *                           list<array>}
     */
    private static function node(PowerFeed $feed, array $seen): array
    {
        $asset = $feed->asset;
        $children = in_array($asset->getKey(), $seen, true) ? [] : PowerFeed::where('source_asset_id', $asset->getKey())->with('asset.manufacturer')->get()
            ->map(fn (PowerFeed $child) => self::node($child, [...$seen, $asset->getKey()]))->all();

        return ['feed' => $feed, 'asset' => $asset, 'load' => (int) $asset->power_watts + array_sum(array_column($children, 'load')), 'capacity' => $asset->power_capacity_w, 'children' => $children];
    }
}

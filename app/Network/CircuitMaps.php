<?php

namespace App\Network;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Circuit;
use App\Models\CircuitMap;
use App\Models\File;
use App\Models\Location;
use App\Models\PrivateNetwork;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Facades\Validator;

/**
 * The circuit map: the current client's circuits drawn between their locations, with an Internet cloud that every
 * internet circuit reaches and a cloud for each private network, and the positions people dragged them to. Read with network.view, placed and reset
 * with network.manage, both on the plan's Network. Positions are screen state for the map only; the API and assistants
 * have no part in them.
 */
final class CircuitMaps
{
    public const INTERNET = 'internet';

    /** A dragged position stays on a sane canvas. */
    private const LIMIT = 100000;

    /**
     * Every location a circuit reaches, the Internet cloud when an internet circuit exists, each private network a
     * circuit runs into, each circuit as a line, and the circuits that cannot be drawn because an end is not recorded,
     * with the end that is, for the client in view.
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>, loose: list<array<string, mixed>>, positions: object}
     */
    public function data(?Actor $actor): array
    {
        Authorize::to($actor, 'network.view', Feature::Network);

        $circuits = Circuit::with(['vendor', 'aLocation', 'zLocation', 'aAsset.location', 'zAsset.location', 'privateNetwork'])
            ->orderByRaw("field(status, 'active', 'planned', 'disconnected')")->orderBy('kind')->get();

        $nodes = [];
        $edges = [];
        $loose = [];
        foreach ($circuits as $circuit) {
            $a = $circuit->endLocation('a');
            $z = $circuit->endLocation('z');
            if (in_array($circuit->kind, Circuit::TO_PROVIDER, true)) {
                // An internet or cellular circuit runs from its location to the internet, whichever end the location
                // was recorded on.
                [$a, $z] = [$a ?? $z, null];
            }
            foreach (array_filter([$a, $z]) as $location) {
                $nodes[$location->public_id] ??= $this->locationNode($location);
            }

            $network = $z === null ? $circuit->privateNetwork : null;
            $target = $z?->public_id ?? $network?->public_id ?? (in_array($circuit->kind, Circuit::TO_PROVIDER, true) ? self::INTERNET : null);
            if ($a === null || $target === null) {
                $loose[] = [...$this->circuit($circuit), 'source' => ($a ?? $z ?? $network)?->public_id, 'reason' => match (true) {
                    $network !== null => 'It does not start at a location',
                    $a === null && $z === null => 'Neither end is at a location',
                    $z === null && isset(PrivateNetwork::KINDS[$circuit->kind]) => 'No second location or private network',
                    default => 'One end is not at a location',
                }];

                continue;
            }
            if ($target === self::INTERNET) {
                $nodes[self::INTERNET] ??= ['id' => self::INTERNET, 'name' => 'Internet', 'type' => 'internet'];
            } elseif ($network !== null) {
                $nodes[$target] ??= ['id' => $target, 'name' => $network->name, 'type' => 'network'];
            }
            $edges[] = [...$this->circuit($circuit), 'source' => $a->public_id, 'target' => $target];
        }

        $nodes = $this->withImages($actor, array_values($nodes));
        $order = ['internet' => 0, 'network' => 1, 'location' => 2];
        usort($nodes, fn (array $x, array $y) => [$order[$x['type']], $x['name']] <=> [$order[$y['type']], $y['name']]);
        $ids = array_column($nodes, 'id');

        return [
            'nodes' => $nodes,
            'edges' => $edges,
            'loose' => $loose,
            'positions' => (object) array_intersect_key(CircuitMap::first()?->positions ?? [], array_flip($ids)),
        ];
    }

    /**
     * Keeps where someone dragged locations and clouds to: positions by node id, merged into those already kept.
     *
     * @param  array<string, mixed>  $positions  {"loc_...": {"x": 10, "y": 20}}
     */
    public function place(?Actor $actor, array $positions): void
    {
        Authorize::to($actor, 'network.manage', Feature::Network);

        Validator::make(['positions' => $positions], [
            'positions' => ['required', 'array', 'max:500'],
            'positions.*' => ['required', 'array:x,y'],
            'positions.*.x' => ['required', 'numeric', 'between:-'.self::LIMIT.','.self::LIMIT],
            'positions.*.y' => ['required', 'numeric', 'between:-'.self::LIMIT.','.self::LIMIT],
        ])->validate();

        $known = [self::INTERNET, ...Location::whereIn('public_id', array_keys($positions))->pluck('public_id'),
            ...PrivateNetwork::whereIn('public_id', array_keys($positions))->pluck('public_id')];
        $positions = array_intersect_key($positions, array_flip($known));
        if ($positions === []) {
            return;
        }

        $map = CircuitMap::firstOrNew();
        $map->positions = [...($map->positions ?? []), ...array_map(fn (array $p) => ['x' => round((float) $p['x'], 1), 'y' => round((float) $p['y'], 1)], $positions)];
        $map->save();
    }

    /** Back to the automatic layout: every kept position forgotten. */
    public function reset(?Actor $actor): void
    {
        Authorize::to($actor, 'network.manage', Feature::Network);

        CircuitMap::first()?->update(['positions' => null]);
    }

    /** @return array<string, mixed> */
    private function locationNode(Location $location): array
    {
        return [
            'id' => $location->public_id,
            'name' => $location->name,
            'type' => 'location',
            'url' => route('locations.show', $location),
            'address' => implode(', ', $location->addressLines()),
            'image_file_id' => $location->image_file_id,
            'lat' => $location->latitude,
            'lng' => $location->longitude,
            'unplaced' => $location->placed() ? null : match (true) {
                ! $location->hasAddress() => 'No address',
                $location->geocoded_at !== null => 'Address not found. Enter its latitude and longitude on the location.',
                default => 'Looking up the address',
            },
        ];
    }

    /**
     * Each location's image thumbnail for its street map popup, for those who may see files; the file's key is
     * replaced by the image's address, so no integer key leaves.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function withImages(?Actor $actor, array $nodes): array
    {
        $visible = app(Tenancy::class)->tenant()->hasFeature(Feature::Files) && ($actor === null || $actor->can('files.view'));
        $ids = $visible ? array_filter(array_column($nodes, 'image_file_id')) : [];
        $files = $ids === [] ? collect() : File::whereIn('id', $ids)->whereNull('content_deleted_at')->get()->keyBy('id');

        return array_map(function (array $node) use ($files) {
            if ($node['type'] !== 'location') {
                return $node;
            }
            $file = $files->get($node['image_file_id']);
            unset($node['image_file_id']);

            return [...$node, 'image' => $file ? route('files.image', ['file' => $file, 'thumb' => 1]) : null];
        }, $nodes);
    }

    /** @return array<string, mixed> */
    private function circuit(Circuit $circuit): array
    {
        return [
            'id' => $circuit->public_id,
            'label' => $circuit->label(),
            'provider' => $circuit->providerName() ?? 'No provider',
            'kind' => $circuit->kind,
            'kindLabel' => $circuit->kindLabel(),
            'status' => $circuit->status,
            'statusLabel' => $circuit->statusLabel(),
            'speed' => $circuit->speed,
            'circuitId' => $circuit->circuit_id,
            'ends' => $circuit->endName('a').' to '.$circuit->endName('z'),
            'url' => route('network.circuits.show', $circuit),
        ];
    }
}

<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\Connection;
use App\Models\Port;

/**
 * A device's ports drawn from its port count, the ports someone described, and its connections. A connection end is
 * matched to a port by the port number it records, or failing that by the last number in its port name, so Gi1/0/24,
 * port 24 and 24 are all port 24.
 */
final class PortPanel
{
    /**
     * A patch panel's rear connections go in rear, rear_label and rear_far; connection is its front.
     *
     * @return array{ports: array<int, array{number: int, port: ?Port, connection: ?Connection, label: ?string, far: ?Asset, far_port: ?string, mismatch: ?string, rear: ?Connection, rear_label: ?string, rear_far: ?Asset}>, other: list<array{label: string, port: string}>}
     */
    public static function for(Asset $asset): array
    {
        $count = max((int) $asset->port_count, (int) $asset->ports()->max('number'));
        $described = $asset->ports()->with(['nativeVlan', 'taggedVlans', 'lag'])->get()->keyBy('number');
        $ports = [];
        for ($n = 1; $n <= $count; $n++) {
            $ports[$n] = ['number' => $n, 'port' => $described->get($n), 'connection' => null, 'label' => null, 'far' => null, 'far_port' => null, 'mismatch' => null,
                'rear' => null, 'rear_label' => null, 'rear_far' => null];
        }
        $other = [];
        $panel = $asset->network_role === 'patch_panel';

        foreach (Connection::touching($asset)->with(['aAsset', 'zAsset', 'aCircuit.vendor', 'zCircuit.vendor'])->orderBy('id')->get() as $connection) {
            $here = $connection->endOf($asset);
            $there = Connection::otherEnd($here);
            $name = (string) $connection->{$here.'_port'};
            $number = $connection->{$here.'_port_number'} ?? (preg_match('/(\d+)\s*$/', $name, $m) ? (int) $m[1] : null);

            // A patch panel's rear (punch down) side is a second connection on the same port number.
            if ($panel && $number !== null && isset($ports[$number]) && $connection->sideOf($here) === 'rear') {
                if ($ports[$number]['rear'] === null) {
                    $ports[$number]['rear'] = $connection;
                    $ports[$number]['rear_label'] = $connection->describe($there);
                    $ports[$number]['rear_far'] = $there === 'a' ? $connection->aAsset : $connection->zAsset;
                } else {
                    $other[] = ['label' => $connection->describe($there), 'port' => $name];
                }
            } elseif ($number !== null && isset($ports[$number]) && $ports[$number]['connection'] === null) {
                $ports[$number]['connection'] = $connection;
                $ports[$number]['label'] = $connection->describe($there);
                $ports[$number]['far'] = $there === 'a' ? $connection->aAsset : $connection->zAsset;
                $ports[$number]['far_port'] = $connection->{$there.'_port'};
                $farNumber = $connection->{$there.'_port_number'};
                $farPort = $ports[$number]['far'] && $farNumber
                    ? Port::with(['nativeVlan', 'taggedVlans'])->where('asset_id', $ports[$number]['far']->getKey())->where('number', $farNumber)->first() : null;
                if ($ports[$number]['port'] && $farPort) {
                    $ports[$number]['mismatch'] = self::mismatch($ports[$number]['port'], $farPort);
                }
            } else {
                $other[] = ['label' => $connection->describe($there), 'port' => $name];
            }
        }

        return ['ports' => $ports, 'other' => $other];
    }

    /**
     * Why the two ends of a link would not pass traffic as recorded, or null. Only ends that record a mode
     * or a VLAN are compared, so nothing is flagged until someone documents both sides.
     */
    public static function mismatch(Port $here, Port $there): ?string
    {
        if (! ($here->mode || $here->native_vlan_id) || ! ($there->mode || $there->native_vlan_id)) {
            return null;
        }
        if ($here->mode && $there->mode && $here->carriesTags() !== $there->carriesTags()) {
            return ($here->carriesTags() ? 'Trunk' : 'Access').' here, '.($there->carriesTags() ? 'trunk' : 'access').' on the far end.';
        }
        if ($here->native_vlan_id !== $there->native_vlan_id) {
            $name = fn (Port $p) => $p->nativeVlan ? 'VLAN '.$p->nativeVlan->number : 'none';

            return 'Untagged '.$name($here).' here, '.$name($there).' on the far end.';
        }
        if ($here->carriesTags() && $there->carriesTags() && ! $here->tagged_all && ! $there->tagged_all) {
            $mine = $here->taggedVlans->pluck('number');
            $theirs = $there->taggedVlans->pluck('number');
            $onlyHere = $mine->diff($theirs);
            $onlyThere = $theirs->diff($mine);
            if ($onlyHere->isNotEmpty() || $onlyThere->isNotEmpty()) {
                return 'Tagged VLANs differ: '.collect([
                    $onlyHere->isNotEmpty() ? $onlyHere->join(', ').' only here' : null,
                    $onlyThere->isNotEmpty() ? $onlyThere->join(', ').' only on the far end' : null,
                ])->filter()->join('; ').'.';
            }
        }

        return null;
    }

    /**
     * The faceplate: ports in number order, a new block wherever the type changes (24 RJ45, then 2 SFP,
     * then 2 SFP+), the way switches are built. On a switch each block is two rows, first above second
     * (odd above even for copper numbered from 1); servers and storage, and small devices, draw one row.
     *
     * @param  array<int, array<string, mixed>>  $ports
     * @return list<list<list<array<string, mixed>>>> blocks, each a list of rows
     */
    public static function layout(Asset $asset, array $ports): array
    {
        $blocks = [];
        $previous = null;
        foreach ($ports as $p) {
            $kind = $p['port']?->kind ?: 'rj45';
            if ($kind !== $previous) {
                $blocks[] = [];
                $previous = $kind;
            }
            $blocks[array_key_last($blocks)][] = $p;
        }
        $twoRows = self::twoRows($asset);

        return array_map(function (array $block) use ($twoRows) {
            if (! $twoRows || count($block) < 2) {
                return [$block];
            }

            return [array_values(array_filter($block, fn ($i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY)), array_values(array_filter($block, fn ($i) => $i % 2 === 1, ARRAY_FILTER_USE_KEY))];
        }, $blocks);
    }

    /** Drawn as two rows, odd above even, like most switches; servers and storage in one row. */
    public static function twoRows(Asset $asset): bool
    {
        return ! in_array($asset->network_role, ['server', 'storage'], true) && (int) $asset->port_count > 8;
    }
}

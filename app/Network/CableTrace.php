<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\Connection;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Support\Collection;

/**
 * The whole path a connection is part of, through patch panels. At a panel end the path crosses to the same port on the
 * panel's other side and follows the connection there.
 */
final class CableTrace
{
    public const MAX_HOPS = 20;

    /**
     * Every cable on the path, end to end, each with the end it is entered from, so the path reads in one direction.
     *
     * @return list<array{connection: Connection, from: string, to: string}>
     */
    public function path(Connection $start): array
    {
        $seen = [$start->getKey() => true];
        $back = $this->walk($start, 'a', $seen);
        $forward = $this->walk($start, 'z', $seen);

        $hops = array_map(fn (array $hop) => ['connection' => $hop['connection'], 'from' => $hop['to'], 'to' => $hop['from']], array_reverse($back));
        $hops[] = ['connection' => $start, 'from' => 'a', 'to' => 'z'];

        return [...$hops, ...$forward];
    }

    /**
     * From one end of a connection outward, through each patch panel, until the path ends.
     *
     * @param  array<int, true>  $seen
     * @return list<array{connection: Connection, from: string, to: string}>
     */
    private function walk(Connection $connection, string $end, array &$seen): array
    {
        $hops = [];
        while (count($seen) < self::MAX_HOPS && ($next = $this->through($connection, $end, $seen))) {
            [$connection, $entered] = $next;
            $seen[$connection->getKey()] = true;
            $end = Connection::otherEnd($entered);
            $hops[] = ['connection' => $connection, 'from' => $entered, 'to' => $end];
        }

        return $hops;
    }

    /**
     * The connection on the other side of a patch panel from this end, and which of its ends is on the panel.
     *
     * @param  array<int, true>  $seen
     * @return array{0: Connection, 1: string}|null
     */
    private function through(Connection $connection, string $end, array $seen): ?array
    {
        $panel = $end === 'a' ? $connection->aAsset : $connection->zAsset;
        $number = $connection->{$end.'_port_number'};
        if (! $panel || $panel->network_role !== 'patch_panel' || ! $number) {
            return null;
        }
        $otherSide = $connection->sideOf($end) === 'front' ? 'rear' : 'front';

        foreach ($this->onPanel($panel) as $candidate) {
            if (isset($seen[$candidate->getKey()])) {
                continue;
            }
            foreach (['a', 'z'] as $e) {
                if ((int) $candidate->{$e.'_asset_id'} === (int) $panel->getKey() && $candidate->{$e.'_port_number'} === $number && $candidate->sideOf($e) === $otherSide) {
                    return [$candidate, $e];
                }
            }
        }

        return null;
    }

    /** @var array<int, Collection<int, Connection>> */
    private array $panels = [];

    /** @return Collection<int, Connection> */
    private function onPanel(Asset $panel): Collection
    {
        return $this->panels[$panel->getKey()] ??= Connection::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->touching($panel)
            ->with(['aAsset', 'zAsset', 'aCircuit.vendor', 'zCircuit.vendor'])->get();
    }
}

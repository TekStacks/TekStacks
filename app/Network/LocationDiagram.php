<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\Location;

/**
 * A location's network as Mermaid, drawn from the records each time so it cannot drift: its circuits, its equipment
 * with a network role, anything they connect to, and the connections between them.
 */
final class LocationDiagram
{
    /** Mermaid shapes per role; circuits are stadiums. */
    private const SHAPES = [
        'firewall' => ['{{', '}}'], 'router' => ['([', '])'], 'switch' => ['[', ']'], 'access_point' => ['>', ']'],
        'server' => ['[[', ']]'], 'storage' => ['[(', ')]'], 'ups' => ['[/', '/]'], 'other' => ['[', ']'],
    ];

    /** @var array<string, string> node key => node id */
    private array $ids = [];

    /** @var list<string> */
    private array $lines = [];

    /** Null when the location has nothing to draw. */
    public function for(Location $location): ?string
    {
        $this->ids = [];
        $this->lines = ['graph TD'];

        $devices = Asset::active()->with('type')->where('location_id', $location->getKey())->ofTypes(Asset::DIAGRAM_TYPES)->get();
        $circuits = Circuit::with(['vendor', 'aAsset', 'zAsset'])->where('status', '!=', 'disconnected')
            ->where(fn ($q) => $q->where('a_location_id', $location->getKey())->orWhere('z_location_id', $location->getKey()))->get();
        $connections = Connection::with(['aAsset', 'zAsset', 'aCircuit.vendor', 'zCircuit.vendor'])
            ->where(fn ($q) => $q->whereIn('a_asset_id', $devices->modelKeys())->orWhereIn('z_asset_id', $devices->modelKeys())
                ->orWhereIn('a_circuit_id', $circuits->modelKeys())->orWhereIn('z_circuit_id', $circuits->modelKeys()))
            ->get();

        if ($devices->isEmpty() && $circuits->isEmpty()) {
            return null;
        }

        $devices->each(fn (Asset $asset) => $this->asset($asset));
        foreach ($circuits as $circuit) {
            $id = $this->circuit($circuit);
            // The end at this location lands on a piece of equipment: draw that link.
            $lands = (int) $circuit->a_location_id === (int) $location->getKey() ? $circuit->aAsset : $circuit->zAsset;
            if ($lands) {
                $this->lines[] = "    {$id} --- {$this->asset($lands)}";
            }
        }
        foreach ($connections as $connection) {
            $a = $this->end($connection, 'a');
            $z = $this->end($connection, 'z');
            if ($a && $z) {
                $label = self::text(implode(' to ', array_filter([$connection->a_port, $connection->z_port])).($connection->cable_label ? ' ('.$connection->cable_label.')' : ''));
                $this->lines[] = $label === '' ? "    {$a} --- {$z}" : "    {$a} ---|\"{$label}\"| {$z}";
            }
        }

        return implode("\n", $this->lines);
    }

    private function end(Connection $connection, string $end): ?string
    {
        $asset = $end === 'a' ? $connection->aAsset : $connection->zAsset;
        $circuit = $end === 'a' ? $connection->aCircuit : $connection->zCircuit;

        return $asset ? $this->asset($asset) : ($circuit ? $this->circuit($circuit) : null);
    }

    private function asset(Asset $asset): string
    {
        return $this->node('a'.$asset->getKey(), function (string $id) use ($asset) {
            [$open, $close] = self::SHAPES[$asset->network_role] ?? ['[', ']'];
            $label = self::text($asset->networkName()).($asset->networkRoleLabel() ? '<br/>'.self::text($asset->networkRoleLabel()) : '');

            return "    {$id}{$open}\"{$label}\"{$close}";
        });
    }

    private function circuit(Circuit $circuit): string
    {
        return $this->node('c'.$circuit->getKey(), fn (string $id) => "    {$id}([\"".self::text($circuit->label()).($circuit->speed ? '<br/>'.self::text($circuit->speed) : '').'"])');
    }

    private function node(string $key, callable $define): string
    {
        if (! isset($this->ids[$key])) {
            $this->ids[$key] = 'n'.count($this->ids);
            $this->lines[] = $define($this->ids[$key]);
        }

        return $this->ids[$key];
    }

    /** Label text Mermaid cannot misread: quotes and markup characters become entities. */
    private static function text(string $value): string
    {
        return strtr(trim($value), ['"' => '#quot;', '<' => '#lt;', '>' => '#gt;', '|' => '#124;', "\n" => ' ']);
    }
}

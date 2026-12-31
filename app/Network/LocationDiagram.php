<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\Location;
use App\Models\PrivateNetwork;

/**
 * A location's network as Mermaid, drawn from the records each time so it cannot drift: its equipment with a network
 * role, anything there it connects to, the connections between them, and its circuits, each continued to the other
 * location, the private network or the internet. Another location is one box, without its equipment.
 */
final class LocationDiagram
{
    /** Mermaid shapes per role; circuits are stadiums. */
    private const SHAPES = [
        'firewall' => ['{{', '}}'], 'router' => ['([', '])'], 'switch' => ['[', ']'], 'access_point' => ['>', ']'],
        'server' => ['[[', ']]'], 'storage' => ['[(', ')]'], 'ups' => ['[/', '/]'], 'other' => ['[', ']'],
    ];

    /** What drawing a circuit reads. */
    private const CIRCUIT = ['vendor', 'aLocation', 'zLocation', 'aAsset.location', 'zAsset.location', 'privateNetwork'];

    /** @var array<string, string> node key => node id */
    private array $ids = [];

    /** @var list<string> */
    private array $lines = [];

    private Location $location;

    /** Null when the location has nothing to draw. */
    public function for(Location $location): ?string
    {
        $this->location = $location;
        $this->ids = [];
        $this->lines = ['graph TD'];

        $devices = Asset::active()->with('type')->where('location_id', $location->getKey())->ofTypes(Asset::DIAGRAM_TYPES)->get();
        $circuits = Circuit::with(self::CIRCUIT)->where('status', '!=', 'disconnected')
            ->withEndAt($location->getKey())->get();
        $connections = Connection::with(['aAsset.location', 'zAsset.location', 'aCircuit' => fn ($q) => $q->with(self::CIRCUIT), 'zCircuit' => fn ($q) => $q->with(self::CIRCUIT)])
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
            $lands = $circuit->endLocation('a')?->is($location) ? $circuit->aAsset : $circuit->zAsset;
            if ($lands && ! $this->isElsewhere($lands)) {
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

    /**
     * The node a connection's end is drawn at. Equipment at another location is that location's box, or nothing on a
     * circuit's connection, since the circuit is drawn to where it goes. A disconnected circuit is not drawn.
     */
    private function end(Connection $connection, string $end): ?string
    {
        [$asset, $circuit] = $end === 'a' ? [$connection->aAsset, $connection->aCircuit] : [$connection->zAsset, $connection->zCircuit];

        if ($asset && $this->isElsewhere($asset)) {
            return $asset->location && ! $connection->aCircuit && ! $connection->zCircuit ? $this->place($asset->location) : null;
        }

        return $asset ? $this->asset($asset) : ($circuit && $circuit->status !== 'disconnected' ? $this->circuit($circuit) : null);
    }

    private function isElsewhere(Asset $asset): bool
    {
        return $asset->location_id !== null && $asset->location_id !== $this->location->getKey();
    }

    private function place(Location $location): string
    {
        return $this->node('l'.$location->getKey(), fn (string $id) => "    {$id}(\"".self::text($location->name).'")');
    }

    private function network(PrivateNetwork $network): string
    {
        return $this->node('p'.$network->getKey(), fn (string $id) => "    {$id}((\"".self::text($network->name).'"))');
    }

    private function asset(Asset $asset): string
    {
        return $this->node('a'.$asset->getKey(), function (string $id) use ($asset) {
            [$open, $close] = self::SHAPES[$asset->network_role] ?? ['[', ']'];
            $label = self::text($asset->networkName()).($asset->networkRoleLabel() ? '<br/>'.self::text($asset->networkRoleLabel()) : '');

            return "    {$id}{$open}\"{$label}\"{$close}";
        });
    }

    /** A circuit's node, with the line to where it goes the first time it is drawn. */
    private function circuit(Circuit $circuit): string
    {
        $drawn = isset($this->ids['c'.$circuit->getKey()]);
        $label = implode('<br/>', array_map(self::text(...), array_filter([$circuit->label(), $circuit->speed, $circuit->status === 'planned' ? $circuit->statusLabel() : null])));
        $id = $this->node('c'.$circuit->getKey(), fn (string $id) => "    {$id}([\"{$label}\"])");

        if (! $drawn) {
            $far = $circuit->farLocation($this->location);
            $goes = match (true) {
                in_array($circuit->kind, Circuit::TO_PROVIDER, true) => $this->node('internet', fn (string $id) => "    {$id}((\"Internet\"))"),
                $far !== null => $this->place($far),
                $circuit->privateNetwork !== null => $this->network($circuit->privateNetwork),
                default => null,
            };
            if ($goes) {
                $this->lines[] = "    {$id} --- {$goes}";
            }
        }

        return $id;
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

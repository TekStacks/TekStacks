<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Network\Concerns\WritesNetwork;
use App\Tenancy\OrganizationScope;
use App\Writes\Conflict;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Connections between equipment, and to circuits, with the cable that makes them, as the equipment page records them;
 * the port map records them through Ports. Also the console cable from a device to a console server port. Each needs
 * network.manage and the plan's network.
 */
final class Cables
{
    use WritesNetwork;

    /**
     * Adds a connection from a port on $asset, or changes $connection, one of its connections, from this end.
     *
     * @param  array<string, mixed>  $data  port, side, other_asset_id or other_circuit_id (integer keys in the client),
     *                                      other_port, other_side, note and the cable fields
     */
    public function connect(?Actor $actor, Asset $asset, array $data, ?Connection $connection = null): Connection
    {
        $this->authorize($actor);
        if ($connection !== null && ! Connection::touching($asset)->whereKey($connection->getKey())->exists()) {
            throw new Conflict('That connection is not on this equipment.');
        }
        $data = NetworkForms::clean($data);
        $organizationId = (int) $asset->organization_id;
        Validator::make($data, [
            'port' => ['nullable', 'string', 'max:60'],
            'side' => ['nullable', Rule::in(array_keys(Connection::SIDES))],
            'other_asset_id' => ['nullable', 'required_without:other_circuit_id', 'integer', self::inClient(Asset::class, $organizationId, 'Pick one of the listed equipment.'),
                fn (string $attribute, mixed $value, \Closure $fail) => (int) $value !== (int) $asset->getKey() || $fail('A connection goes to other equipment.')],
            'other_port' => ['nullable', 'string', 'max:60'],
            'other_side' => ['nullable', Rule::in(array_keys(Connection::SIDES))],
            'other_circuit_id' => ['nullable', 'integer', self::inClient(Circuit::class, $organizationId, 'Pick one of the listed circuits.')],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['other_asset_id.required_without' => 'Choose the equipment or the circuit at the other end.'], ['other_asset_id' => 'equipment', 'other_circuit_id' => 'circuit'])->validate();

        $connection ??= new Connection(['a_asset_id' => $asset->getKey()]);
        $here = $connection->exists ? $connection->endOf($asset) : 'a';
        $there = Connection::otherEnd($here);
        // A patch panel end needs its port number and side, so a trace can pass through the panel.
        $panel = fn (?int $id) => $id && Asset::withoutGlobalScope(OrganizationScope::class)->find($id)?->network_role === 'patch_panel';
        $number = fn (?string $port) => $port !== null && preg_match('/(\d+)\s*$/', $port, $m) ? (int) $m[1] : null;
        $other = filled($data['other_asset_id'] ?? null) ? (int) $data['other_asset_id'] : null;
        $herePanel = $panel($asset->getKey());
        $therePanel = $panel($other);
        $connection->fill([
            $here.'_port' => $data['port'] ?? null, 'note' => $data['note'] ?? null, ...NetworkForms::cableData($data),
            $there.'_asset_id' => $other, $there.'_port' => $other ? ($data['other_port'] ?? null) : null, $there.'_circuit_id' => $other ? null : ($data['other_circuit_id'] ?? null),
            $here.'_side' => $herePanel ? ($data['side'] ?? 'front') : null,
            $there.'_side' => $therePanel ? ($data['other_side'] ?? 'front') : null,
        ]);
        if ($herePanel) {
            $connection->{$here.'_port_number'} = $number($data['port'] ?? null);
        }
        if ($therePanel) {
            $connection->{$there.'_port_number'} = $number($data['other_port'] ?? null);
        }
        $connection->forceFill(['organization_id' => $connection->organization_id ?? $asset->organization_id])->save();

        return $connection;
    }

    /**
     * Describes the cable of a connection and its note, leaving both ends as they are.
     *
     * @param  array<string, mixed>  $data  cable_type, cable_color, cable_length, cable_length_unit, cable_label, note; only those given change
     */
    public function saveCable(?Actor $actor, Connection $connection, array $data): Connection
    {
        $this->authorize($actor);
        $data = NetworkForms::clean(array_intersect_key($data, array_flip(['cable_type', 'cable_color', 'cable_length', 'cable_length_unit', 'cable_label', 'note'])));
        Validator::make($data, [
            'cable_type' => ['nullable', Rule::in(array_keys(Connection::CABLE_TYPES))],
            'cable_color' => ['nullable', Rule::in(array_keys(Connection::CABLE_COLORS))],
            'cable_length' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'cable_length_unit' => ['nullable', Rule::in(array_keys(Connection::LENGTH_UNITS))],
            'cable_label' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['cable_type' => 'type', 'cable_color' => 'color', 'cable_length' => 'length', 'cable_length_unit' => 'length unit', 'cable_label' => 'label'])->validate();

        $cable = NetworkForms::cableData([...NetworkForms::cableFill($connection), ...$data]);
        $connection->fill([...$cable, ...(array_key_exists('note', $data) ? ['note' => $data['note']] : [])])->save();

        return $connection;
    }

    /** Only the record goes; nothing is unplugged. */
    public function disconnect(?Actor $actor, Connection $connection): void
    {
        $this->authorize($actor);

        $connection->delete();
    }

    /**
     * Cables $asset's console port to port $port of a console server, or with no server removes its console cable. A
     * console server port takes one device: with $replace, another device's cable on it is deleted; without, the write
     * is refused.
     */
    public function console(?Actor $actor, Asset $asset, ?Asset $server, ?int $port = null, ?string $cableLabel = null, bool $replace = false): ?Connection
    {
        $this->authorize($actor);
        $existing = self::consoleOf($asset);
        if ($server === null) {
            $existing?->delete();

            return null;
        }
        if ((int) $server->organization_id !== (int) $asset->organization_id || $server->network_role !== 'console_server') {
            throw new Conflict('Console cables go to a console server of the equipment\'s own client.');
        }
        $cableLabel = filled($cableLabel) ? trim($cableLabel) : null;
        Validator::make(['port' => $port, 'cable_label' => $cableLabel], [
            'port' => ['required', 'integer', 'between:1,'.max(1, (int) $server->port_count)],
            'cable_label' => ['nullable', 'string', 'max:60'],
        ], [], ['port' => 'its port'])->validate();

        $taken = Connection::touching($server)->whereKeyNot($existing?->getKey() ?? 0)->get()
            ->filter(fn (Connection $c) => $c->{$c->endOf($server).'_port_number'} === $port);
        if ($taken->isNotEmpty() && ! $replace) {
            throw new Conflict('Port '.$port.' of '.$server->networkName().' already has a console cable.');
        }

        $connection = $existing ?? new Connection;
        $here = $existing ? $existing->endOf($asset) : 'a';
        $there = Connection::otherEnd($here);
        $connection->fill([
            $here.'_asset_id' => $asset->getKey(), $here.'_port' => 'Console', $here.'_port_number' => null, $here.'_circuit_id' => null,
            $there.'_asset_id' => $server->getKey(), $there.'_port' => $server->ports()->where('number', $port)->value('name') ?: (string) $port,
            $there.'_port_number' => $port, $there.'_circuit_id' => null,
            'cable_type' => 'console', 'cable_label' => $cableLabel,
        ]);
        $connection->forceFill(['organization_id' => $connection->organization_id ?? $asset->organization_id])->save();
        $taken->each->delete();

        return $connection;
    }

    /** The device's connection to a console server port, if any. */
    public static function consoleOf(Asset $asset): ?Connection
    {
        return Connection::touching($asset)->with(['aAsset', 'zAsset'])->get()
            ->first(fn (Connection $c) => (($c->endOf($asset) === 'a' ? $c->zAsset : $c->aAsset)?->network_role === 'console_server'));
    }
}

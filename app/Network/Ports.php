<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\Lag;
use App\Models\Port;
use App\Models\Vlan;
use App\Network\Concerns\WritesNetwork;
use App\Tenancy\OrganizationScope;
use App\Writes\Conflict;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A device's ports: how many it has and of what type, each port's description, VLANs and connection, and its link
 * aggregation groups. Each needs network.manage and the plan's network. VLANs, LAGs, far equipment and circuits arrive
 * as public ids, resolved in the device's client.
 */
final class Ports
{
    use WritesNetwork;

    /** How many ports to draw; null clears. */
    public function setCount(?Actor $actor, Asset $asset, mixed $count): void
    {
        $this->authorize($actor);
        $count = filled($count) ? $count : null;
        Validator::make(['port_count' => $count], ['port_count' => ['nullable', 'integer', 'between:1,512']], [], ['port_count' => 'ports'])->validate();

        $asset->forceFill(['port_count' => $count === null ? null : (int) $count])->save();
    }

    /**
     * Lays the ports out from runs of the same type, speed and PoE (PortLayout). Throws InvalidArgumentException
     * outside 1 to 512 ports.
     *
     * @param  list<array{count: int|string, kind?: ?string, speed?: ?string, poe?: ?string}>  $runs
     */
    public function layout(?Actor $actor, Asset $asset, array $runs): int
    {
        $this->authorize($actor);

        return app(PortLayout::class)->apply($asset, $runs);
    }

    /**
     * Describes port $number and makes its connection (both sides of a patch panel port) match, from either end. A far
     * port holds one connection: with $replace, anything else on it is deleted; without, the write is refused.
     *
     * @param  array<string, mixed>  $data  name, kind, speed, poe, technology, is_uplink, mode, native_vlan, tagged_all,
     *                                      tagged, lag, note, and for each side ('' or 'rear_' on a patch panel) far_asset,
     *                                      far_port, far_side, far_circuit, the cable fields and cable_note
     */
    public function save(?Actor $actor, Asset $asset, int $number, array $data, bool $replace = false): void
    {
        $this->authorize($actor);
        $data = NetworkForms::clean($data);
        $this->validate($asset, $number, $data);

        DB::transaction(function () use ($asset, $number, $data, $replace) {
            $fields = Arr::only($data, ['name', 'kind', 'speed', 'poe', 'technology', 'mode', 'note']);
            $trunk = in_array($fields['mode'] ?? null, ['trunk', 'hybrid'], true);
            $tagged = $trunk && ! ($data['tagged_all'] ?? false) ? $this->vlans($asset, $data['tagged'] ?? [])->modelKeys() : [];
            $port = $asset->ports()->firstOrNew(['number' => $number]);
            $port->fill([...$fields, 'is_uplink' => (bool) ($data['is_uplink'] ?? false), 'tagged_all' => $trunk && (bool) ($data['tagged_all'] ?? false)]);
            $port->native_vlan_id = $this->vlans($asset, array_filter([$data['native_vlan'] ?? null]))->first()?->getKey();
            $port->lag_id = filled($data['lag'] ?? null) ? $asset->lags()->where('public_id', $data['lag'])->value('id') : null;
            if ($port->exists || array_filter($fields) !== [] || $port->is_uplink || $port->native_vlan_id || $port->lag_id || $tagged !== []) {
                $port->save();
                $port->taggedVlans()->sync($tagged);
            }
            if ($number > (int) $asset->port_count) {
                $asset->forceFill(['port_count' => $number])->save();
            }

            $entry = PortPanel::for($asset)['ports'][$number] ?? [];
            if ($asset->network_role === 'patch_panel') {
                $this->link($asset, $number, $port, $data, '', 'front', $entry['connection'] ?? null, $replace);
                $this->link($asset, $number, $port, $data, 'rear_', 'rear', $entry['rear'] ?? null, $replace);
            } else {
                $this->link($asset, $number, $port, $data, '', null, $entry['connection'] ?? null, $replace);
            }
        });
    }

    /**
     * Saves port $number as save() does and keeps its row even when nothing describes it, as a company import restores
     * every port its export carries.
     *
     * @param  array<string, mixed>  $data  as for save()
     */
    public function restore(?Actor $actor, Asset $asset, int $number, array $data): Port
    {
        return DB::transaction(function () use ($actor, $asset, $number, $data) {
            $this->save($actor, $asset, $number, $data);

            return $asset->ports()->firstOrCreate(['number' => $number]);
        });
    }

    /**
     * A link aggregation group on the device, with exactly the member ports given (port numbers); ports past the
     * device's count are left out.
     *
     * @param  array<string, mixed>  $data  name, protocol, note, ports
     */
    public function addLag(?Actor $actor, Asset $asset, array $data): Lag
    {
        $this->authorize($actor);

        $lag = (new Lag(['protocol' => 'lacp']))->forceFill(['asset_id' => $asset->getKey()]);
        $this->fillLag($lag, $asset, $data);

        return $lag;
    }

    /** @param  array<string, mixed>  $data  as for addLag; without ports, it is left with none */
    public function saveLag(?Actor $actor, Lag $lag, array $data): Lag
    {
        $this->authorize($actor);

        $this->fillLag($lag, $lag->asset, $data);

        return $lag;
    }

    /** Its ports stay, outside any group. */
    public function deleteLag(?Actor $actor, Lag $lag): void
    {
        $this->authorize($actor);

        // The ports are let go one by one before the group goes, so each has an audit entry; the foreign key would
        // otherwise clear them unrecorded.
        DB::transaction(function () use ($lag) {
            $lag->ports()->get()->each(fn (Port $port) => $port->forceFill(['lag_id' => null])->save());
            $lag->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    private function fillLag(Lag $lag, Asset $asset, array $data): void
    {
        $fields = NetworkForms::clean(Arr::only($data, ['name', 'protocol', 'note']));
        Validator::make([...$fields, 'ports' => $data['ports'] ?? []], [
            'name' => [...($lag->exists ? ['sometimes'] : []), 'required', 'string', 'max:40'],
            'protocol' => ['sometimes', 'required', Rule::in(array_keys(Lag::PROTOCOLS))],
            'note' => ['nullable', 'string', 'max:255'],
            'ports' => ['array'],
            'ports.*' => ['integer'],
        ])->validate();

        DB::transaction(function () use ($lag, $asset, $fields, $data) {
            $lag->fill($fields)->save();
            $numbers = array_map('intval', $data['ports'] ?? []);
            // One save each, so every port taken out has its own audit entry.
            $lag->ports()->whereNotIn('number', $numbers)->get()->each(fn (Port $port) => $port->forceFill(['lag_id' => null])->save());
            foreach ($numbers as $n) {
                if ($n >= 1 && $n <= (int) $asset->port_count) {
                    $port = $asset->ports()->firstOrNew(['number' => $n]);
                    $port->lag_id = $lag->getKey();
                    $port->save();
                }
            }
        });
    }

    /** @param  array<string, mixed>  $data */
    private function validate(Asset $asset, int $number, array $data): void
    {
        $organizationId = (int) $asset->organization_id;
        $vlan = self::publicIdInClient(Vlan::class, $organizationId, 'Pick one of the listed VLANs.');
        $far = [];
        foreach (['', 'rear_'] as $prefix) {
            $far += [
                $prefix.'far_asset' => ['nullable', 'string', self::publicIdInClient(Asset::class, $organizationId, 'Pick one of the listed equipment.'),
                    fn (string $attribute, mixed $value, \Closure $fail) => $value !== $asset->public_id || $fail('A port does not connect to its own equipment.')],
                $prefix.'far_port' => ['nullable', 'integer', 'min:1'],
                $prefix.'far_side' => ['nullable', Rule::in(array_keys(Connection::SIDES))],
                $prefix.'far_circuit' => ['nullable', 'string', self::publicIdInClient(Circuit::class, $organizationId, 'Pick one of the listed circuits.')],
                $prefix.'cable_note' => ['nullable', 'string', 'max:255'],
            ];
        }

        Validator::make(['number' => $number, ...$data], [
            'number' => ['integer', 'between:1,512'],
            'name' => ['nullable', 'string', 'max:60'],
            'kind' => ['nullable', Rule::in(array_keys(Port::KINDS))],
            'speed' => ['nullable', 'string', 'max:20'],
            'poe' => ['nullable', Rule::in(array_keys(Port::POE))],
            'technology' => ['nullable', Rule::in(array_keys(Port::TECHNOLOGIES))],
            'is_uplink' => ['nullable', 'boolean'],
            'mode' => ['nullable', Rule::in(array_keys(Port::MODES))],
            'native_vlan' => ['nullable', 'string', $vlan],
            'tagged_all' => ['nullable', 'boolean'],
            'tagged' => ['nullable', 'array'],
            'tagged.*' => ['string', $vlan],
            'lag' => ['nullable', 'string', fn (string $attribute, mixed $value, \Closure $fail) => $asset->lags()->where('public_id', $value)->exists() || $fail('Pick one of the listed link aggregations.')],
            'note' => ['nullable', 'string', 'max:255'],
            ...$far,
        ], [], ['native_vlan' => 'VLAN', 'tagged' => 'tagged VLANs', 'lag' => 'link aggregation', 'far_asset' => 'equipment', 'far_port' => 'its port', 'far_circuit' => 'circuit'])->validate();
    }

    /** @param  array<int, string>  $publicIds */
    private function vlans(Asset $asset, array $publicIds): Collection
    {
        return $publicIds === [] ? new Collection : Vlan::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $asset->organization_id)->whereIn('public_id', $publicIds)->get();
    }

    /** Makes one connection from port $number ($side of a patch panel, or null) match the form, from either end. */
    private function link(Asset $asset, int $number, Port $port, array $data, string $prefix, ?string $side, ?Connection $existing, bool $replace): void
    {
        $far = filled($data[$prefix.'far_asset'] ?? null)
            ? Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $asset->organization_id)->where('public_id', $data[$prefix.'far_asset'])->first() : null;
        $circuit = ! $far && filled($data[$prefix.'far_circuit'] ?? null)
            ? Circuit::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $asset->organization_id)->where('public_id', $data[$prefix.'far_circuit'])->first() : null;

        if (! $far && ! $circuit) {
            $existing?->delete();

            return;
        }

        $farNumber = $far && filled($data[$prefix.'far_port'] ?? null) ? (int) $data[$prefix.'far_port'] : null;
        $farName = $farNumber ? ($far->ports()->where('number', $farNumber)->value('name') ?: (string) $farNumber) : null;
        $farSide = $far?->network_role === 'patch_panel' ? (($data[$prefix.'far_side'] ?? 'front') === 'rear' ? 'rear' : 'front') : null;

        // A far port (one side of it, on a patch panel) holds one connection.
        $taken = $far && $farNumber ? Connection::touching($far)->whereKeyNot($existing?->getKey() ?? 0)->get()
            ->filter(fn (Connection $c) => $c->{$c->endOf($far).'_port_number'} === $farNumber && ($farSide === null || $c->sideOf($c->endOf($far)) === $farSide)) : collect();
        if ($taken->isNotEmpty() && ! $replace) {
            throw new Conflict('Port '.$farNumber.' of '.$far->networkName().' is already connected.');
        }

        $connection = $existing ?? new Connection;
        $here = $existing ? $existing->endOf($asset) : 'a';
        $there = Connection::otherEnd($here);
        $connection->fill([
            $here.'_asset_id' => $asset->getKey(), $here.'_port' => $port->name ?: (string) $number, $here.'_port_number' => $number, $here.'_circuit_id' => null, $here.'_side' => $side,
            $there.'_asset_id' => $far?->getKey(), $there.'_port' => $farName, $there.'_port_number' => $farNumber, $there.'_circuit_id' => $circuit?->getKey(), $there.'_side' => $farSide,
            ...NetworkForms::cableData($data, $prefix),
            // The connection's own note, which only the API sends here; the port map leaves it as it is.
            ...(array_key_exists($prefix.'cable_note', $data) ? ['note' => $data[$prefix.'cable_note']] : []),
        ]);
        $connection->forceFill(['organization_id' => $connection->organization_id ?? $asset->organization_id])->save();
        $taken->each->delete();
    }
}

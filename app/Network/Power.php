<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\PowerCircuit;
use App\Models\PowerFeed;
use App\Models\Room;
use App\Network\Concerns\WritesNetwork;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Power: a room's circuits, what feeds each piece of equipment, and what the equipment draws and can supply. Each needs
 * network.manage and the plan's network.
 */
final class Power
{
    use WritesNetwork;

    /** @param  array<string, mixed>  $data  name, panel, breaker, receptacle, voltage, amps, note */
    public function addCircuit(?Actor $actor, Room $room, array $data): PowerCircuit
    {
        $this->authorize($actor);

        $circuit = new PowerCircuit($this->validatedCircuit(null, $data));
        $circuit->room_id = $room->getKey();
        $circuit->organization_id = $room->organization_id;
        $circuit->save();

        return $circuit;
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function saveCircuit(?Actor $actor, PowerCircuit $circuit, array $data): PowerCircuit
    {
        $this->authorize($actor);

        $circuit->update($this->validatedCircuit($circuit, $data));

        return $circuit;
    }

    /** Equipment fed from it loses that feed. */
    public function deleteCircuit(?Actor $actor, PowerCircuit $circuit): void
    {
        $this->authorize($actor);

        $circuit->delete();
    }

    /** Feeds $asset from a UPS or PDU, or from a circuit, of its own client: on an outlet, and on its A or B side. */
    public function addFeed(?Actor $actor, Asset $asset, Asset|PowerCircuit $source, ?string $outlet = null, ?string $side = null): PowerFeed
    {
        $this->authorize($actor);
        $outlet = filled($outlet) ? trim($outlet) : null;
        $side = filled($side) ? $side : null;
        Validator::make(['outlet' => $outlet, 'side' => $side], ['outlet' => ['nullable', 'string', 'max:20'], 'side' => ['nullable', Rule::in(['A', 'B'])]])->validate();
        match (true) {
            (int) $source->organization_id !== (int) $asset->organization_id => throw new Conflict('Power comes from a UPS, PDU or circuit of the equipment\'s own client.'),
            $source instanceof Asset && $source->is($asset) => throw new Conflict('Equipment cannot feed itself.'),
            $source instanceof Asset && ! in_array($source->network_role, Asset::POWER_TYPES, true) => throw new Conflict('Only a UPS or PDU feeds other equipment.'),
            default => null,
        };

        $feed = new PowerFeed(['outlet' => $outlet, 'side' => $side]);
        $source instanceof Asset ? $feed->source_asset_id = $source->getKey() : $feed->power_circuit_id = $source->getKey();
        $asset->powerFeeds()->save($feed);

        return $feed;
    }

    public function removeFeed(?Actor $actor, PowerFeed $feed): void
    {
        $this->authorize($actor);

        $feed->delete();
    }

    /**
     * What the equipment draws, and for a UPS or PDU what it can supply, in watts. Empty clears; supply is only kept
     * for a UPS or PDU.
     *
     * @param  array{power_watts?: mixed, power_capacity_w?: mixed}  $data
     */
    public function saveDraw(?Actor $actor, Asset $asset, array $data): void
    {
        $this->authorize($actor);
        $data = array_map(fn ($v) => filled($v) ? $v : null, Arr::only($data, ['power_watts', 'power_capacity_w']));
        Validator::make($data, [
            'power_watts' => ['nullable', 'integer', 'between:0,100000'],
            'power_capacity_w' => ['nullable', 'integer', 'between:0,1000000'],
        ], [], ['power_watts' => 'draws', 'power_capacity_w' => 'can supply'])->validate();

        $asset->forceFill([
            'power_watts' => isset($data['power_watts']) ? (int) $data['power_watts'] : null,
            'power_capacity_w' => isset($data['power_capacity_w']) && in_array($asset->network_role, Asset::POWER_TYPES, true) ? (int) $data['power_capacity_w'] : null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedCircuit(?PowerCircuit $circuit, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new PowerCircuit)->getFillable()));
        Validator::make($data, [
            'name' => [...($circuit === null ? [] : ['sometimes']), 'required', 'string', 'max:120'],
            'panel' => ['nullable', 'string', 'max:60'],
            'breaker' => ['nullable', 'string', 'max:20'],
            'receptacle' => ['nullable', 'string', 'max:20'],
            'voltage' => ['nullable', 'integer', 'between:1,1000'],
            'amps' => ['nullable', 'integer', 'between:1,1000'],
            'note' => ['nullable', 'string', 'max:255'],
        ])->validate();

        return $data;
    }
}

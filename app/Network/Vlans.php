<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Location;
use App\Models\Subnet;
use App\Models\Vlan;
use App\Network\Concerns\WritesNetwork;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * A client's VLANs: add, edit and delete. Each needs network.manage and the plan's network. A VLAN is at one or more
 * locations, or every location with none, and its subnets are where it is. A number is used once per location, and a
 * VLAN at every location shares its number with no other.
 */
final class Vlans
{
    use WritesNetwork;

    /** @param  array<string, mixed>  $data  number, name, location_ids (integer keys in the client), description */
    public function add(?Actor $actor, array $data): Vlan
    {
        $this->authorize($actor);

        [$fields, $locationIds] = $this->validated(null, $data);

        return DB::transaction(function () use ($fields, $locationIds) {
            $vlan = Vlan::create($fields);
            $this->place($vlan, $locationIds ?? []);

            return $vlan;
        });
    }

    /** @param  array<string, mixed>  $data  the fields to change; location_ids replaces its locations */
    public function save(?Actor $actor, Vlan $vlan, array $data): Vlan
    {
        $this->authorize($actor);

        [$fields, $locationIds] = $this->validated($vlan, $data);

        return DB::transaction(function () use ($vlan, $fields, $locationIds) {
            $vlan->update($fields);
            if ($locationIds !== null) {
                $this->place($vlan, $locationIds);
            }

            return $vlan;
        });
    }

    /** Subnets on it stay where it was, without a VLAN. */
    public function delete(?Actor $actor, Vlan $vlan): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($vlan) {
            $locationIds = $vlan->locations()->pluck('locations.id')->all();
            foreach ($vlan->subnets()->get() as $subnet) {
                $subnet->locations()->sync($locationIds);
            }
            $vlan->delete();
        });
    }

    /**
     * Sets its locations, and marks it updated when they change.
     *
     * @param  list<int>  $locationIds
     */
    private function place(Vlan $vlan, array $locationIds): void
    {
        $from = Placement::names($vlan->locations()->get());
        if (array_merge(...array_values($vlan->locations()->sync($locationIds))) !== []) {
            $vlan->touchQuietly();
        }
        self::logLocations($vlan, $from, Placement::names($vlan->locations()->get()));
    }

    /**
     * The form's rules, with text trimmed and empty text null. An edit is checked as the VLAN will be after it.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<int>|null} the fields, and the locations when the write names them
     */
    private function validated(?Vlan $vlan, array $data): array
    {
        $fields = NetworkForms::clean(Arr::only($data, (new Vlan)->getFillable()));
        $organizationId = NetworkForms::organizationId($vlan?->organization_id);
        $after = [...($vlan?->only($vlan->getFillable()) ?? []), ...$fields, 'location_ids' => $data['location_ids'] ?? []];
        $locationIds = self::locationIds($data);
        $placedAt = $locationIds ?? ($vlan?->locations()->pluck('locations.id')->all() ?? []);

        Validator::make($after, [
            'number' => ['required', 'integer', 'between:1,4094', function (string $attribute, mixed $value, Closure $fail) use ($vlan, $organizationId, $placedAt) {
                if (Vlan::numberTaken($organizationId, (int) $value, $placedAt, $vlan)) {
                    $fail('That VLAN number is already used at one of these locations.');
                }
            }],
            'name' => ['required', 'string', 'max:120'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => ['integer', self::inClient(Location::class, $organizationId, 'Pick one of the listed locations.')],
            'description' => ['nullable', 'string', 'max:65535'],
        ], [], ['location_ids' => 'locations'])->after(function ($validator) use ($vlan, $organizationId, $locationIds) {
            // Its subnets move with it, so each is checked at the locations it is moving to.
            foreach ($vlan === null || $locationIds === null ? [] : $vlan->subnets()->get() as $subnet) {
                if ($other = Subnet::overlapping($organizationId, $subnet->cidr(), $locationIds, $subnet)) {
                    $validator->errors()->add('location_ids', "{$subnet->network} on this VLAN is already recorded at one of these locations, as {$other->name}.");

                    return;
                }
            }
        })->validate();

        return [$fields, $locationIds];
    }
}

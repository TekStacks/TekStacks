<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\IpAddress;
use App\Models\IpRange;
use App\Models\Location;
use App\Models\Subnet;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Network\Concerns\WritesNetwork;
use App\Tenancy\OrganizationScope;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * A client's subnets, the named ranges inside them and the addresses recorded in them. Each needs network.manage and
 * the plan's network.
 */
final class Subnets
{
    use WritesNetwork;

    /**
     * Adds a subnet to the current client, or inside $within, in that subnet's client.
     *
     * @param  array<string, mixed>  $data  the subnet's fillable fields; vlan_id an integer key in the client; location_ids
     *                                      integer keys in the client, only without a VLAN; circuit_id makes it that
     *                                      circuit's IP block
     */
    public function add(?Actor $actor, array $data, ?Subnet $within = null): Subnet
    {
        $this->authorize($actor);

        $circuit = $this->circuit($data, $within?->organization_id);
        [$fields, $locationIds] = $this->validated(null, $data, $within?->organization_id);
        $subnet = new Subnet($fields);
        if ($within !== null) {
            $subnet->forceFill(['organization_id' => $within->organization_id]);
        }

        return DB::transaction(function () use ($actor, $subnet, $data, $circuit, $locationIds) {
            $from = Placement::names([]);
            $subnet->save();
            $this->place($subnet, $locationIds, $from);
            if (array_key_exists('circuit_id', $data)) {
                app(Circuits::class)->linkSubnet($actor, $subnet, $circuit);
            }

            return $subnet;
        });
    }

    /**
     * @param  array<string, mixed>  $data  the fields to change; location_ids replaces its own locations; circuit_id (an
     *                                      integer key in the client, or null) makes it that circuit's IP block, or no
     *                                      circuit's
     */
    public function save(?Actor $actor, Subnet $subnet, array $data): Subnet
    {
        $this->authorize($actor);

        $circuit = $this->circuit($data, $subnet->organization_id);
        [$fields, $locationIds] = $this->validated($subnet, $data, $subnet->organization_id);

        return DB::transaction(function () use ($actor, $subnet, $data, $fields, $circuit, $locationIds) {
            $from = Placement::names($subnet->effectiveLocations());
            $subnet->update($fields);
            $this->place($subnet, $locationIds, $from);
            if (array_key_exists('circuit_id', $data)) {
                app(Circuits::class)->linkSubnet($actor, $subnet, $circuit);
            }

            return $subnet;
        });
    }

    /**
     * Sets its own locations: none while it is on a VLAN, else the ones the write names, and marks it updated when they
     * change. Logs where it moved to.
     *
     * @param  list<int>|null  $locationIds  null keeps the ones it has
     */
    private function place(Subnet $subnet, ?array $locationIds, string $from): void
    {
        $changes = match (true) {
            $subnet->vlan_id !== null => $subnet->locations()->sync([]),
            $locationIds !== null => $subnet->locations()->sync($locationIds),
            default => [],
        };
        if (array_merge(...array_values($changes)) !== []) {
            $subnet->touchQuietly();
        }
        $subnet->unsetRelation('locations')->unsetRelation('vlan');
        self::logLocations($subnet, $from, Placement::names($subnet->effectiveLocations()));
    }

    /**
     * The circuit `circuit_id` names in the client, checked before anything is written.
     *
     * @param  array<string, mixed>  $data
     */
    private function circuit(array $data, ?int $organizationId): ?Circuit
    {
        if (blank($data['circuit_id'] ?? null)) {
            return null;
        }

        return Circuit::withoutGlobalScope(OrganizationScope::class)->where('organization_id', NetworkForms::organizationId($organizationId))
            ->whereKey($data['circuit_id'])->first()
            ?? throw ValidationException::withMessages(['circuit_id' => 'Pick one of this client\'s circuits.']);
    }

    /** Its recorded addresses go with it. */
    public function delete(?Actor $actor, Subnet $subnet): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($subnet) {
            $subnet->addresses->each->delete();
            $subnet->delete();
        });
    }

    /** @param  array<string, mixed>  $data  name, start_address, end_address, note */
    public function addRange(?Actor $actor, Subnet $subnet, array $data): IpRange
    {
        $this->authorize($actor);

        $range = $subnet->ranges()->make($this->validatedRange($subnet, null, $data));
        $range->forceFill(['organization_id' => $subnet->organization_id])->save();

        return $range;
    }

    /** @param  array<string, mixed>  $data */
    public function saveRange(?Actor $actor, IpRange $range, array $data): IpRange
    {
        $this->authorize($actor);

        $range->update($this->validatedRange($range->subnet, $range, $data));

        return $range;
    }

    /** Only the name goes; the addresses recorded in it stay. */
    public function deleteRange(?Actor $actor, IpRange $range): void
    {
        $this->authorize($actor);

        $range->delete();
    }

    /**
     * @param  array<string, mixed>  $data  address, kind, asset_id or virtual_machine_id (integer keys in the subnet's
     *                                      client), holder, hostname, note
     */
    public function addAddress(?Actor $actor, Subnet $subnet, array $data): IpAddress
    {
        $this->authorize($actor);

        $ip = $subnet->addresses()->make($this->validatedAddress($subnet, null, $data));
        $ip->forceFill(['organization_id' => $subnet->organization_id])->save();

        return $ip;
    }

    /** @param  array<string, mixed>  $data */
    public function saveAddress(?Actor $actor, IpAddress $ip, array $data): IpAddress
    {
        $this->authorize($actor);

        $ip->update($this->validatedAddress($ip->subnet, $ip, $data));

        return $ip;
    }

    /** It becomes free in its subnet. */
    public function deleteAddress(?Actor $actor, IpAddress $ip): void
    {
        $this->authorize($actor);

        $ip->delete();
    }

    /**
     * The form's rules, with text trimmed and empty text null. An edit is checked as the subnet will be after it: on a
     * VLAN, at the VLAN's locations.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<int>|null} the fields, and its own locations when the write names them
     */
    private function validated(?Subnet $subnet, array $data, ?int $organizationId): array
    {
        $locationIds = self::locationIds($data);
        $raw = $data;
        $data = NetworkForms::clean(Arr::only($data, (new Subnet)->getFillable()));
        $organizationId = NetworkForms::organizationId($organizationId);
        $after = [...($subnet?->only($subnet->getFillable()) ?? []), ...$data, 'location_ids' => $raw['location_ids'] ?? []];
        $vlan = filled($after['vlan_id'] ?? null)
            ? Vlan::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($after['vlan_id'])->first() : null;
        $placedAt = match (true) {
            $vlan !== null => $vlan->locations()->pluck('locations.id')->all(),
            $locationIds !== null => $locationIds,
            default => $subnet?->locations()->pluck('locations.id')->all() ?? [],
        };
        $cidr = rescue(fn () => Cidr::parse((string) ($after['network'] ?? '')), null, false);
        $inside = fn (string $what) => function (string $attribute, mixed $value, Closure $fail) use ($cidr, $what) {
            if (Cidr::pack((string) $value) === null) {
                $fail("Enter the {$what} as an address, such as 10.0.5.1.");
            } elseif ($cidr && ! $cidr->contains((string) $value)) {
                $fail("The {$what} has to be inside {$cidr}.");
            }
        };

        Validator::make($after, [
            'network' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) use ($subnet, $organizationId, $placedAt) {
                try {
                    $network = Cidr::parse((string) $value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());

                    return;
                }
                if ($other = Subnet::overlapping($organizationId, $network, $placedAt, $subnet)) {
                    $fail("{$other->network} is already recorded at one of these locations, as {$other->name}.");
                }
            }],
            'name' => ['required', 'string', 'max:120'],
            'location_ids' => ['nullable', 'array', function (string $attribute, mixed $value, Closure $fail) use ($after, $locationIds) {
                if (filled($after['vlan_id'] ?? null) && $locationIds !== null && $locationIds !== []) {
                    $fail('A subnet on a VLAN is where its VLAN is.');
                }
            }],
            'location_ids.*' => ['integer', self::inClient(Location::class, $organizationId, 'Pick one of the listed locations.')],
            'vlan_id' => ['nullable', 'integer', self::inClient(Vlan::class, $organizationId, 'Pick one of the listed VLANs.')],
            'gateway' => ['nullable', 'string', 'max:45', $inside('gateway')],
            'dns_servers' => ['nullable', 'string', 'max:255'],
            'dhcp_start' => ['nullable', 'string', 'max:45', 'required_with:dhcp_end', $inside('start of the pool')],
            'dhcp_end' => ['nullable', 'string', 'max:45', 'required_with:dhcp_start', $inside('end of the pool'), function (string $attribute, mixed $value, Closure $fail) use ($after) {
                $start = Cidr::pack((string) ($after['dhcp_start'] ?? ''));
                $end = Cidr::pack((string) $value);
                if ($start !== null && $end !== null && (strlen($start) !== strlen($end) || $end < $start)) {
                    $fail('The pool has to end after it starts.');
                }
            }],
            'description' => ['nullable', 'string', 'max:65535'],
        ], [], ['location_ids' => 'locations', 'vlan_id' => 'VLAN', 'dns_servers' => 'DNS servers', 'dhcp_start' => 'DHCP pool from', 'dhcp_end' => 'DHCP pool to'])->validate();

        return [$data, $locationIds];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedRange(Subnet $subnet, ?IpRange $range, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new IpRange)->getFillable()));
        $after = [...($range?->only($range->getFillable()) ?? []), ...$data];
        $cidr = $subnet->cidr();
        $inside = fn (string $what) => function (string $attribute, mixed $value, Closure $fail) use ($cidr, $what) {
            if (Cidr::pack((string) $value) === null) {
                $fail("Enter the {$what} as an address, such as ".inet_ntop($cidr->firstHost()).'.');
            } elseif (! $cidr->contains((string) $value)) {
                $fail("The {$what} has to be inside {$cidr}.");
            }
        };

        Validator::make($after, [
            'name' => ['required', 'string', 'max:120'],
            'start_address' => ['required', 'string', 'max:45', $inside('start')],
            'end_address' => ['required', 'string', 'max:45', $inside('end'), function (string $attribute, mixed $value, Closure $fail) use ($subnet, $range, $after) {
                $start = Cidr::pack((string) ($after['start_address'] ?? ''));
                $end = Cidr::pack((string) $value);
                if ($start === null || $end === null) {
                    return;
                }
                if (strlen($start) !== strlen($end) || $end < $start) {
                    $fail('The range has to end after it starts.');

                    return;
                }
                $other = $subnet->ranges()->whereKeyNot($range?->getKey() ?? 0)->where('start_packed', '<=', $end)->where('end_packed', '>=', $start)->first();
                if ($other) {
                    $fail("It overlaps {$other->name} ({$other->start_address} to {$other->end_address}).");
                }
            }],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['start_address' => 'from', 'end_address' => 'to'])->validate();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedAddress(Subnet $subnet, ?IpAddress $ip, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new IpAddress)->getFillable()));
        $after = [...($ip?->only($ip->getFillable()) ?? []), ...$data];

        Validator::make($after, [
            'address' => ['required', 'string', 'max:45', function (string $attribute, mixed $value, Closure $fail) use ($subnet, $ip) {
                $packed = Cidr::pack((string) $value);
                if ($packed === null) {
                    $fail('Enter an address, such as 10.0.5.20.');
                } elseif (! $subnet->cidr()->contains((string) $value)) {
                    $fail("The address has to be inside {$subnet->network}.");
                } elseif (IpAddress::withoutGlobalScope(OrganizationScope::class)->where('subnet_id', $subnet->id)->where('packed', $packed)->whereKeyNot($ip?->getKey() ?? 0)->exists()) {
                    $fail('That address is already recorded.');
                }
            }],
            'kind' => ['required', Rule::in(array_keys(IpAddress::KINDS))],
            'asset_id' => ['nullable', 'integer', self::inClient(Asset::class, $subnet->organization_id, 'Pick one of the listed equipment.')],
            'virtual_machine_id' => ['nullable', 'integer', 'prohibits:asset_id', self::inClient(VirtualMachine::class, $subnet->organization_id, 'Pick one of the listed virtual machines.')],
            'holder' => ['nullable', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['virtual_machine_id.prohibits' => 'An address is on equipment or a virtual machine, not both.'], ['asset_id' => 'equipment', 'virtual_machine_id' => 'virtual machine', 'holder' => 'what holds it'])->validate();

        return $data;
    }
}

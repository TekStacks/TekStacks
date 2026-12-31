<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Location;
use App\Models\PrivateNetwork;
use App\Models\Subnet;
use App\Models\Vendor;
use App\Network\Concerns\WritesNetwork;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidationValidator;

/**
 * A client's circuits: internet, MPLS, VPLS, point to point, dark fiber and cellular. Each needs network.manage and the
 * plan's network. Deleting is for a circuit that was never real.
 */
final class Circuits
{
    use WritesNetwork;

    /** Why a circuit cannot name the one picked as the circuit it replaces. */
    public const REPLACES_LOOP = 'A circuit cannot replace itself or one that already replaces it.';

    /**
     * @param  array<string, mixed>  $data  the circuit's fillable fields; vendor_id an integer key in the company, the
     *                                      ends' location and equipment, private_network_id and subnet_id (its IP block)
     *                                      integer keys in the client, as are upstream_circuit_id (the circuit it reaches the
     *                                      internet through) and replaces_circuit_id
     * @param  bool  $asRecorded  keeps a circuit recorded elsewhere as it is, missing a provider or an end its kind needs or not
     */
    public function add(?Actor $actor, array $data, bool $asRecorded = false): Circuit
    {
        $this->authorize($actor);

        return Circuit::create($this->validated(null, $data, $asRecorded));
    }

    /**
     * @param  array<string, mixed>  $data  the fields to change
     * @param  bool  $asRecorded  writes only the fields given, clearing none and asking for no provider or end
     */
    public function save(?Actor $actor, Circuit $circuit, array $data, bool $asRecorded = false): Circuit
    {
        $this->authorize($actor);

        $circuit->update($this->validated($circuit, $data, $asRecorded));

        return $circuit;
    }

    /**
     * Makes $subnet the IP block of $circuit, from the subnet's side: any other circuit naming it lets go, and with no
     * circuit none names it any more.
     */
    public function linkSubnet(?Actor $actor, Subnet $subnet, ?Circuit $circuit): void
    {
        $this->authorize($actor);

        if ($circuit !== null && $circuit->organization_id !== $subnet->organization_id) {
            throw ValidationException::withMessages(['circuit_id' => 'Pick one of this client\'s circuits.']);
        }
        DB::transaction(function () use ($subnet, $circuit) {
            Circuit::withoutGlobalScope(OrganizationScope::class)->where('subnet_id', $subnet->getKey())->whereKeyNot($circuit?->getKey() ?? 0)->get()
                ->each(fn (Circuit $other) => $other->update(['subnet_id' => null]));
            if ($circuit !== null && (int) $circuit->subnet_id !== (int) $subnet->getKey()) {
                $circuit->update(['subnet_id' => $subnet->getKey()]);
            }
        });
    }

    /**
     * Marks a circuit disconnected on a day, changing nothing else, so one recorded without its provider or an end can be.
     *
     * @param  string  $on  the day it ended, as YYYY-MM-DD
     */
    public function disconnect(?Actor $actor, Circuit $circuit, string $on): Circuit
    {
        $this->authorize($actor);
        Validator::make(['disconnected_on' => $on], ['disconnected_on' => ['required', 'date']], [], ['disconnected_on' => 'disconnected'])->validate();

        $circuit->update(['status' => 'disconnected', 'disconnected_on' => $on]);

        return $circuit;
    }

    public function delete(?Actor $actor, Circuit $circuit): void
    {
        $this->authorize($actor);

        $circuit->delete();
    }

    /**
     * The form's rules, with text trimmed and empty text null. An edit is checked as the circuit will be after it, with
     * the ends its kind needs, and one far end: a private network or a second location. A new kind clears what it does
     * not use, owning it what came with its provider, and leaving disconnected its date, unless it is written as recorded.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Circuit $circuit, array $data, bool $asRecorded): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new Circuit)->getFillable()));
        $organizationId = NetworkForms::organizationId($circuit?->organization_id);
        $location = self::inClient(Location::class, $organizationId, 'Pick one of the listed locations.');
        $equipment = self::inClient(Asset::class, $organizationId, 'Pick one of the listed equipment.');

        // A new kind drops what only the one before it had, unless it is given a private network of its own. A kind outside
        // the list is refused below.
        if (! $asRecorded && $circuit !== null && is_string($data['kind'] ?? null) && isset(Circuit::KINDS[$data['kind']])) {
            $data = [...$data, ...array_fill_keys(Circuit::fieldsLost($circuit->kind, $data['kind']), null), ...Arr::only($data, ['private_network_id'])];
        }
        // A circuit back in service, or planned again, is not disconnected.
        if (! $asRecorded && $circuit?->status === 'disconnected' && isset($data['status']) && $data['status'] !== 'disconnected') {
            $data['disconnected_on'] = null;
        }
        if (array_key_exists('owned', $data)) {
            $data['owned'] ??= false;
        }
        $owned = in_array($data['owned'] ?? $circuit?->owned, [true, 1, '1'], true);
        // An owned circuit lets go of its provider and what came with it. One given anew is refused below.
        if (! $asRecorded && $owned) {
            $data = [...array_fill_keys(Circuit::FROM_PROVIDER, null), ...$data];
        }
        $after = [...($circuit?->only($circuit->getFillable()) ?? []), ...$data];

        Validator::make($after, [
            'vendor_id' => [$asRecorded ? 'nullable' : 'required', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Vendor::whereKey($value)->exists() || $fail('Pick one of the listed vendors.')],
            'kind' => ['required', Rule::in(array_keys(Circuit::KINDS))],
            'owned' => ['boolean', fn (string $attribute, mixed $value, \Closure $fail) => ! $owned || in_array($after['kind'] ?? null, Circuit::OWNABLE, true)
                || $fail(Circuit::ONLY_OWNABLE)],
            'internet_service' => ['nullable', Rule::in(array_keys(Circuit::INTERNET_SERVICES)), fn (string $attribute, mixed $value, \Closure $fail) => $asRecorded
                || ! isset($data['internet_service']) || ($after['kind'] ?? null) === 'internet' || $fail(Circuit::ONLY_INTERNET_HAS_SERVICE)],
            'status' => ['sometimes', 'required', Rule::in(array_keys(Circuit::STATUSES))],
            'circuit_id' => ['nullable', 'string', 'max:255'],
            'secondary_circuit_id' => ['nullable', 'string', 'max:255'],
            'speed' => ['nullable', 'string', 'max:60'],
            'line_number' => ['nullable', 'string', 'max:50'],
            'imei' => ['nullable', 'string', 'max:32'],
            'sim_iccid' => ['nullable', 'string', 'max:32'],
            'planned_install_on' => ['nullable', 'date'],
            'installed_on' => ['nullable', 'date'],
            'disconnected_on' => ['nullable', 'date'],
            'a_location_id' => ['nullable', 'integer', $location],
            'a_asset_id' => ['nullable', 'integer', $equipment],
            'z_location_id' => ['nullable', 'integer', $location],
            'z_asset_id' => ['nullable', 'integer', $equipment],
            'private_network_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($after, $organizationId) {
                $network = PrivateNetwork::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($value)->first();
                $kind = $after['kind'] ?? null;
                $refusal = $network === null || ! is_string($kind) ? 'Pick a private network of the circuit\'s type.' : $network->refuses($kind);
                if ($refusal !== null) {
                    $fail($refusal);
                }
            }],
            'subnet_id' => ['nullable', 'integer', self::inClient(Subnet::class, $organizationId, 'Pick one of this client\'s subnets.'),
                fn (string $attribute, mixed $value, \Closure $fail) => ! ($other = Circuit::withoutGlobalScope(OrganizationScope::class)->where('subnet_id', $value)->whereKeyNot($circuit?->getKey() ?? 0)->with('vendor')->first())
                    || $fail("That subnet is already the IP block of {$other->label()}.")],
            'upstream_circuit_id' => ['nullable', 'integer', self::inClient(Circuit::class, $organizationId, 'Pick one of this client\'s circuits.'),
                fn (string $attribute, mixed $value, \Closure $fail) => ! self::loops($circuit, (int) $value, 'upstream_circuit_id') || $fail('A circuit cannot reach the internet through itself.')],
            'replaces_circuit_id' => ['nullable', 'integer', self::inClient(Circuit::class, $organizationId, 'Pick one of the listed circuits.'),
                fn (string $attribute, mixed $value, \Closure $fail) => ! self::loops($circuit, (int) $value, 'replaces_circuit_id') || $fail(self::REPLACES_LOOP)],
            'support_phone' => ['nullable', 'string', 'max:50'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'billing_account_number' => ['nullable', 'string', 'max:100'],
            'internal_account_number' => ['nullable', 'string', 'max:100'],
            'monthly_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:65535'],
            ...($owned ? array_fill_keys(Circuit::FROM_PROVIDER, ['prohibited']) : []),
        ], ['prohibited' => 'A circuit you own has no :attribute.'], ['vendor_id' => 'provider', 'internet_service' => 'internet service', 'circuit_id' => 'circuit ID', 'planned_install_on' => 'planned install', 'installed_on' => 'installed', 'disconnected_on' => 'disconnected', 'a_location_id' => 'From location', 'a_asset_id' => 'From equipment',
            'z_location_id' => 'To location', 'z_asset_id' => 'To equipment', 'support_phone' => 'support phone', 'monthly_cost' => 'monthly cost',
            'subnet_id' => 'IP block', 'internal_account_number' => 'internal account number', 'secondary_circuit_id' => 'secondary circuit ID',
            'line_number' => 'line number', 'imei' => 'IMEI', 'sim_iccid' => 'SIM ICCID', 'upstream_circuit_id' => 'internet through', 'replaces_circuit_id' => 'replaced circuit',
            'billing_account_number' => 'billing account number'])
            ->after(function (ValidationValidator $validator) use ($after, $organizationId, $asRecorded) {
                if (filled($after['private_network_id'] ?? null) && $far = array_filter(['z_location_id', 'z_asset_id'], fn (string $field) => filled($after[$field] ?? null))) {
                    $validator->errors()->add(reset($far), 'A circuit has a private network or a second location, not both.');
                }
                if ($asRecorded || $validator->errors()->has('kind')) {
                    return;
                }
                foreach (Circuit::missingEnds($after['kind'], self::endsGiven($after, $organizationId)) as $end => $message) {
                    if (! $validator->errors()->hasAny(["{$end}_location_id", "{$end}_asset_id"])) {
                        $validator->errors()->add("{$end}_location_id", $message);
                    }
                }
            })->validate();

        return $data;
    }

    /**
     * The ends the fields give, by a location or by equipment that is at one.
     *
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private static function endsGiven(array $fields, int $organizationId): array
    {
        return array_values(array_filter(['a', 'z'], fn (string $end) => filled($fields["{$end}_location_id"] ?? null)
            || Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($fields["{$end}_asset_id"] ?? null)->whereNotNull('location_id')->exists()));
    }

    /**
     * Whether naming circuit $id leads back to $circuit, directly or along the chain.
     *
     * @param  string  $link  the column that names the next circuit: upstream_circuit_id or replaces_circuit_id
     */
    public static function loops(?Circuit $circuit, int $id, string $link): bool
    {
        if ($circuit === null) {
            return false;
        }
        for ($seen = []; $id && ! isset($seen[$id]); $id = (int) Circuit::withoutGlobalScope(OrganizationScope::class)->whereKey($id)->value($link)) {
            if ($id === (int) $circuit->getKey()) {
                return true;
            }
            $seen[$id] = true;
        }

        return false;
    }
}

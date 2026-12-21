<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Location;
use App\Models\Subnet;
use App\Models\Vendor;
use App\Network\Concerns\WritesNetwork;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A client's circuits: internet, MPLS, point to point, dark fiber and cellular. Each needs network.manage and the
 * plan's network. Deleting is for a circuit that was never real.
 */
final class Circuits
{
    use WritesNetwork;

    /**
     * @param  array<string, mixed>  $data  the circuit's fillable fields; vendor_id an integer key in the company, the
     *                                      ends' location and equipment and subnet_id (its IP block) integer keys in the
     *                                      client, as is upstream_circuit_id (the circuit it reaches the internet through)
     */
    public function add(?Actor $actor, array $data): Circuit
    {
        $this->authorize($actor);

        return Circuit::create($this->validated(null, $data));
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function save(?Actor $actor, Circuit $circuit, array $data): Circuit
    {
        $this->authorize($actor);

        $circuit->update($this->validated($circuit, $data));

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

    public function delete(?Actor $actor, Circuit $circuit): void
    {
        $this->authorize($actor);

        $circuit->delete();
    }

    /**
     * The form's rules, with text trimmed and empty text null. An edit is checked as the circuit will be after it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Circuit $circuit, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new Circuit)->getFillable()));
        $organizationId = NetworkForms::organizationId($circuit?->organization_id);
        $location = self::inClient(Location::class, $organizationId, 'Pick one of the listed locations.');
        $equipment = self::inClient(Asset::class, $organizationId, 'Pick one of the listed equipment.');

        Validator::make([...($circuit?->only($circuit->getFillable()) ?? []), ...$data], [
            'vendor_id' => ['required', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Vendor::whereKey($value)->exists() || $fail('Pick one of the listed vendors.')],
            'kind' => ['required', Rule::in(array_keys(Circuit::KINDS))],
            'status' => ['sometimes', 'required', Rule::in(array_keys(Circuit::STATUSES))],
            'circuit_id' => ['nullable', 'string', 'max:255'],
            'secondary_circuit_id' => ['nullable', 'string', 'max:255'],
            'speed' => ['nullable', 'string', 'max:60'],
            'line_number' => ['nullable', 'string', 'max:50'],
            'imei' => ['nullable', 'string', 'max:32'],
            'sim_iccid' => ['nullable', 'string', 'max:32'],
            'installed_on' => ['nullable', 'date'],
            'a_location_id' => ['nullable', 'integer', $location],
            'a_asset_id' => ['nullable', 'integer', $equipment],
            'z_location_id' => ['nullable', 'integer', $location],
            'z_asset_id' => ['nullable', 'integer', $equipment],
            'subnet_id' => ['nullable', 'integer', self::inClient(Subnet::class, $organizationId, 'Pick one of this client\'s subnets.'),
                fn (string $attribute, mixed $value, \Closure $fail) => ! ($other = Circuit::withoutGlobalScope(OrganizationScope::class)->where('subnet_id', $value)->whereKeyNot($circuit?->getKey() ?? 0)->with('vendor')->first())
                    || $fail("That subnet is already the IP block of {$other->label()}.")],
            'upstream_circuit_id' => ['nullable', 'integer', self::inClient(Circuit::class, $organizationId, 'Pick one of this client\'s circuits.'),
                fn (string $attribute, mixed $value, \Closure $fail) => ! self::loops($circuit, (int) $value) || $fail('A circuit cannot reach the internet through itself.')],
            'support_phone' => ['nullable', 'string', 'max:50'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'billing_account_number' => ['nullable', 'string', 'max:100'],
            'internal_account_number' => ['nullable', 'string', 'max:100'],
            'monthly_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['vendor_id' => 'provider', 'circuit_id' => 'circuit ID', 'installed_on' => 'installed', 'a_location_id' => 'A end location', 'a_asset_id' => 'A end equipment',
            'z_location_id' => 'Z end location', 'z_asset_id' => 'Z end equipment', 'support_phone' => 'support phone', 'monthly_cost' => 'monthly cost',
            'subnet_id' => 'IP block', 'internal_account_number' => 'internal account number', 'secondary_circuit_id' => 'secondary circuit ID',
            'line_number' => 'line number', 'imei' => 'IMEI', 'sim_iccid' => 'SIM ICCID', 'upstream_circuit_id' => 'internet through',
            'billing_account_number' => 'billing account number'])->validate();

        return $data;
    }

    /** Whether reaching the internet through $upstreamId leads back to $circuit, directly or along the chain. */
    private static function loops(?Circuit $circuit, int $upstreamId): bool
    {
        if ($circuit === null) {
            return false;
        }
        for ($id = $upstreamId, $seen = []; $id && ! isset($seen[$id]); $id = (int) Circuit::withoutGlobalScope(OrganizationScope::class)->whereKey($id)->value('upstream_circuit_id')) {
            if ($id === (int) $circuit->getKey()) {
                return true;
            }
            $seen[$id] = true;
        }

        return false;
    }
}

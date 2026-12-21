<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\PublishedService;
use App\Network\Concerns\WritesNetwork;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * What a circuit publishes: NAT and direct rows, VPN peers and the gateway, each with its external address, the
 * internal address or host it reaches and its ports. Needs network.manage and the plan's network. An external address
 * must sit in the circuit's IP block when it has one; an internal one is any address or host name, since VPN peers live
 * in subnets the company does not own.
 */
final class PublishedServices
{
    use WritesNetwork;

    /** @param  array<string, mixed>  $data  the fillable fields; asset_id an integer key in the circuit's client */
    public function add(?Actor $actor, Circuit $circuit, array $data): PublishedService
    {
        $this->authorize($actor);

        $service = new PublishedService($this->validated($circuit, null, $data));
        $service->circuit()->associate($circuit);
        $service->organization_id = $circuit->organization_id;
        $service->save();

        return $service;
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function save(?Actor $actor, PublishedService $service, array $data): PublishedService
    {
        $this->authorize($actor);

        $service->update($this->validated($service->circuit, $service, $data));

        return $service;
    }

    public function delete(?Actor $actor, PublishedService $service): void
    {
        $this->authorize($actor);

        $service->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(Circuit $circuit, ?PublishedService $service, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new PublishedService)->getFillable()));
        $block = $circuit->subnet;

        Validator::make([...($service?->only($service->getFillable()) ?? []), ...$data], [
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(PublishedService::KINDS))],
            'external_address' => ['nullable', 'ip', fn (string $attribute, mixed $value, \Closure $fail) => $block === null || $block->cidr()->contains((string) $value)
                || $fail("The external address must be in the circuit's IP block, {$block->network}.")],
            'internal_address' => ['nullable', 'string', 'max:255'],
            'ports' => ['nullable', 'string', 'max:255'],
            'asset_id' => ['nullable', 'integer', self::inClient(Asset::class, $circuit->organization_id, 'Pick one of the listed equipment.')],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['external_address' => 'external address', 'internal_address' => 'internal address', 'asset_id' => 'equipment'])->validate();

        return $data;
    }
}

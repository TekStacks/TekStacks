<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Circuit;
use App\Models\PrivateNetwork;
use App\Network\Concerns\WritesNetwork;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** A client's private networks: add, edit and delete. Each needs network.manage and the plan's network. */
final class PrivateNetworks
{
    use WritesNetwork;

    /** @param  array<string, mixed>  $data  name, kind (mpls or vpls), notes */
    public function add(?Actor $actor, array $data): PrivateNetwork
    {
        $this->authorize($actor);

        return PrivateNetwork::create($this->validated(null, $data));
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function save(?Actor $actor, PrivateNetwork $network, array $data): PrivateNetwork
    {
        $this->authorize($actor);

        $network->update($this->validated($network, $data));

        return $network;
    }

    /** Circuits on it stay, without a network. */
    public function delete(?Actor $actor, PrivateNetwork $network): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($network) {
            $network->circuits()->get()->each(fn (Circuit $circuit) => $circuit->update(['private_network_id' => null]));
            $network->delete();
        });
    }

    /**
     * The form's rules, with text trimmed and empty text null. An edit is checked as the network will be after it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?PrivateNetwork $network, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new PrivateNetwork)->getFillable()));
        $organizationId = NetworkForms::organizationId($network?->organization_id);

        Validator::make([...($network?->only($network->getFillable()) ?? []), ...$data], [
            'name' => ['bail', 'required', 'string', 'max:120', fn (string $attribute, mixed $value, Closure $fail) => ! PrivateNetwork::nameTaken($organizationId, (string) $value, $network)
                || $fail('There is already a private network with that name.')],
            'kind' => ['required', Rule::in(array_keys(PrivateNetwork::KINDS)), fn (string $attribute, mixed $value, Closure $fail) => $network === null || $value === $network->kind || $network->circuits()->doesntExist()
                || $fail("Circuits are on it, so its type stays {$network->kindLabel()}.")],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['kind' => 'type'])->validate();

        return $data;
    }
}

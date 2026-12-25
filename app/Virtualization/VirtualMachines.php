<?php

namespace App\Virtualization;

use App\Auth\Actor;
use App\Catalog\CustomValues;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\IpAddress;
use App\Models\Subnet;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Network\Cidr;
use App\Network\NetworkForms;
use App\Network\Subnets;
use App\Tenancy\OrganizationScope;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A client's virtual machines and virtual appliances: add, edit and decommission, on every plan, with network.manage.
 * Each belongs to a cluster or a standalone host and may name the host it runs on now, which has to be one of the
 * cluster's; naming only a host that is in a cluster puts it in that cluster. Addresses given are recorded in the
 * client's subnet that holds each, which is the network's own write (network.manage and the plan's network). Never
 * deleted: decommissioning keeps the record and its history.
 */
final class VirtualMachines
{
    /**
     * @param  array<string, mixed>  $data  the fillable fields (cluster_id, host_asset_id and vendor_id integer keys),
     *                                      custom values by key, and addresses: a list of addresses to record on it
     */
    public function add(?Actor $actor, array $data): VirtualMachine
    {
        Authorize::to($actor, 'network.manage');
        [$fields, $addresses] = $this->validated($actor, null, $data);

        return DB::transaction(function () use ($actor, $fields, $addresses) {
            $vm = VirtualMachine::create($fields);
            $this->record($actor, $vm, $addresses);

            return $vm;
        });
    }

    /** @param  array<string, mixed>  $data  the fields to change; addresses given are added to the ones it has */
    public function save(?Actor $actor, VirtualMachine $vm, array $data): VirtualMachine
    {
        Authorize::to($actor, 'network.manage');
        [$fields, $addresses] = $this->validated($actor, $vm, $data);

        return DB::transaction(function () use ($actor, $vm, $fields, $addresses) {
            if (in_array($fields['status'] ?? null, ['active', 'inactive'], true) && $vm->isDecommissioned()) {
                $vm->decommissioned_at = null;
            }
            $vm->update($fields);
            $this->record($actor, $vm, $addresses);

            return $vm;
        });
    }

    /**
     * Ends a virtual machine: decommissioned, kept with its history, cluster and host. With $releaseAddresses its
     * addresses become free in their subnets.
     */
    public function decommission(?Actor $actor, VirtualMachine $vm, bool $releaseAddresses = false): VirtualMachine
    {
        Authorize::to($actor, 'network.manage');
        if ($vm->isDecommissioned()) {
            throw new Conflict("{$vm->name} is already decommissioned.");
        }

        return DB::transaction(function () use ($actor, $vm, $releaseAddresses) {
            $vm->forceFill(['status' => 'decommissioned', 'decommissioned_at' => now()])->save();
            if ($releaseAddresses) {
                $vm->addresses()->get()->each(fn (IpAddress $ip) => app(Subnets::class)->deleteAddress($actor, $ip));
            }

            return $vm;
        });
    }

    /** Removes a virtual machine, for an import undone before anything used it. */
    public function delete(?Actor $actor, VirtualMachine $vm): void
    {
        Authorize::to($actor, 'network.manage');

        $vm->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validated(?Actor $actor, ?VirtualMachine $vm, array $data): array
    {
        $addresses = $data['addresses'] ?? [];
        $fields = NetworkForms::clean(Arr::only($data, array_diff((new VirtualMachine)->getFillable(), ['custom'])));
        $organizationId = NetworkForms::organizationId($vm?->organization_id);
        if (array_key_exists('custom', $data)) {
            CustomValues::assertKnown('virtual_machine', is_array($data['custom']) ? $data['custom'] : null);
            $fields['custom'] = CustomValues::merge($vm?->custom, is_array($data['custom']) ? $data['custom'] : null);
        }

        $after = [...($vm?->only($vm->getFillable()) ?? ['kind' => 'vm', 'status' => 'active']), ...$fields];
        // Naming only a host that is in a cluster puts the machine in that cluster.
        if (! array_key_exists('cluster_id', $fields) && array_key_exists('host_asset_id', $fields) && $fields['host_asset_id'] !== null) {
            $hostCluster = Asset::withoutGlobalScope(OrganizationScope::class)->whereKey($fields['host_asset_id'])->value('cluster_id');
            if ($hostCluster !== null && ($vm === null || $vm->cluster_id === null || (int) $vm->cluster_id !== (int) $hostCluster)) {
                $after['cluster_id'] = $fields['cluster_id'] = $hostCluster;
            }
        }
        if (($after['kind'] ?? 'vm') === 'vm' && $vm?->vendor_id !== null && ! array_key_exists('vendor_id', $fields)) {
            $after['vendor_id'] = $fields['vendor_id'] = null; // A machine that stops being an appliance drops its vendor.
        }

        $host = filled($after['host_asset_id'] ?? null) ? Asset::withoutGlobalScope(OrganizationScope::class)->with('type')->find($after['host_asset_id']) : null;
        Validator::make([...$after, 'custom' => $after['custom'] ?? null, 'addresses' => $addresses], [
            'kind' => ['required', Rule::in(array_keys(VirtualMachine::KINDS))],
            'name' => ['required', 'string', 'max:120'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in($vm?->status === 'decommissioned' && ! array_key_exists('status', $fields) ? array_keys(VirtualMachine::STATUSES) : ['active', 'inactive'])],
            'os' => ['nullable', 'string', 'max:120'],
            'os_version' => ['nullable', 'string', 'max:60'],
            'vendor_id' => ['nullable', 'integer', Rule::prohibitedIf(($after['kind'] ?? 'vm') !== 'appliance'),
                fn (string $attribute, mixed $value, \Closure $fail) => Vendor::whereKey($value)->exists() || $fail('Pick one of the listed vendors.')],
            'vcpus' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'memory_gb' => ['nullable', 'numeric', 'min:0.01', 'max:1048576'],
            'disks' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'cluster_id' => ['nullable', 'integer', 'required_without:host_asset_id', function (string $attribute, mixed $value, \Closure $fail) use ($vm, $organizationId) {
                $cluster = Cluster::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($value)->first();
                match (true) {
                    $cluster === null => $fail('Pick one of this client\'s clusters.'),
                    $cluster->isArchived() && (int) $value !== (int) $vm?->cluster_id => $fail("{$cluster->name} is archived."),
                    default => null,
                };
            }],
            'host_asset_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($host, $organizationId, $after, $vm) {
                match (true) {
                    $host === null || (int) $host->organization_id !== $organizationId => $fail('Pick one of this client\'s hosts.'),
                    ! $host->isHost() => $fail('That equipment is not a host: set a hypervisor on the server or storage first.'),
                    $host->isDisposed() && (int) $value !== (int) $vm?->host_asset_id => $fail('That host is disposed.'),
                    filled($after['cluster_id'] ?? null) && (int) $host->cluster_id !== (int) $after['cluster_id'] => $fail($host->networkName().' is not a host in that cluster.'),
                    default => null,
                };
            }],
            'addresses' => ['array', 'max:50'],
            'addresses.*' => ['string', 'max:45', fn (string $attribute, mixed $value, \Closure $fail) => Cidr::pack((string) $value) !== null || $fail("{$value} is not an address.")],
            ...CustomValues::rules(CustomValues::fields('virtual_machine')),
        ], ['required_without' => 'Name its cluster, or its host for a standalone host.', 'vendor_id.prohibited' => 'Only a virtual appliance names a vendor.'],
            ['host_asset_id' => 'host', 'cluster_id' => 'cluster', 'vendor_id' => 'vendor', 'vcpus' => 'vCPUs', 'memory_gb' => 'memory', 'os' => 'operating system', 'os_version' => 'version'])->validate();

        return [$fields, array_values(array_unique(array_map(fn ($a) => trim((string) $a), $addresses)))];
    }

    /**
     * Records each address on the machine, in the client's most specific subnet that holds it: a new address, or one
     * recorded with nothing holding it. One already held by something else is refused.
     *
     * @param  list<string>  $addresses
     */
    private function record(?Actor $actor, VirtualMachine $vm, array $addresses): void
    {
        $errors = [];
        foreach ($addresses as $i => $address) {
            $packed = Cidr::pack($address);
            $subnet = Subnet::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $vm->organization_id)
                ->where('version', strlen((string) $packed) === 4 ? 4 : 6)->where('range_start', '<=', $packed)->where('range_end', '>=', $packed)
                ->orderByDesc('prefix')->first();
            if ($subnet === null) {
                $errors["addresses.{$i}"] = "No subnet of this client holds {$address}. Add the subnet first.";

                continue;
            }
            $existing = IpAddress::withoutGlobalScope(OrganizationScope::class)->where('subnet_id', $subnet->getKey())->where('packed', $packed)->first();
            if ($existing === null) {
                app(Subnets::class)->addAddress($actor, $subnet, ['address' => $address, 'kind' => 'static', 'virtual_machine_id' => $vm->getKey(), 'hostname' => $vm->hostname]);
            } elseif ((int) $existing->virtual_machine_id === (int) $vm->getKey()) {
                continue;
            } elseif ($existing->asset_id === null && $existing->virtual_machine_id === null && blank($existing->holder)) {
                app(Subnets::class)->saveAddress($actor, $existing, ['virtual_machine_id' => $vm->getKey()]);
            } else {
                $errors["addresses.{$i}"] = "{$address} is already recorded in {$subnet->network} for something else.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}

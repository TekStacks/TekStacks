<?php

namespace App\Http\Resources;

use App\Models\VirtualMachine;
use Illuminate\Http\Request;

/**
 * A virtual machine or virtual appliance, for /v1/virtual-machines: its cluster,
 * the host it runs on now (equipment), its details and the addresses recorded on it. Never equipment.
 *
 * @property VirtualMachine $resource
 */
class VirtualMachineResource extends PublicResource
{
    public const OBJECT = 'virtual_machine';

    public const WITH = ['cluster', 'host', 'vendor', 'addresses.subnet'];

    protected function fields(Request $request): array
    {
        $vm = $this->resource;

        return [
            'kind' => $vm->kind,
            'name' => $vm->name,
            'hostname' => $vm->hostname,
            'status' => $vm->status,
            'cluster' => $this->stub('cluster'),
            'host' => $this->stub('host'),
            'os' => $vm->os,
            'os_version' => $vm->os_version,
            'vendor' => $this->stub('vendor'),
            'vcpus' => $vm->vcpus,
            'memory_gb' => $vm->memory_gb,
            'disks' => $vm->disks,
            'addresses' => $vm->addresses->sortBy('packed')->map(fn ($ip) => ['id' => $ip->public_id, 'address' => $ip->address, 'kind' => $ip->kind,
                'subnet' => self::stubFor($ip->subnet)])->values()->all(),
            'custom' => (object) ($vm->custom ?? []),
            'notes' => $vm->notes,
            'decommissioned_at' => $this->time($vm->decommissioned_at),
        ];
    }
}

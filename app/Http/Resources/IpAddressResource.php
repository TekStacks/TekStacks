<?php

namespace App\Http\Resources;

use App\Models\IpAddress;
use Illuminate\Http\Request;

/**
 * An address recorded in a subnet (static, reserved or DHCP), for /v1/subnets/{sub}/addresses. `holder` is free text;
 * `equipment` the device using it, or `virtual_machine` the virtual machine.
 *
 * @property IpAddress $resource
 */
class IpAddressResource extends PublicResource
{
    public const OBJECT = 'ip_address';

    public const WITH = ['subnet', 'asset', 'virtualMachine'];

    protected function fields(Request $request): array
    {
        return [
            'subnet' => $this->stub('subnet'),
            'address' => $this->resource->address,
            'kind' => $this->resource->kind,
            'equipment' => $this->stub('asset'),
            'virtual_machine' => $this->stub('virtualMachine'),
            'holder' => $this->resource->holder,
            'hostname' => $this->resource->hostname,
            'note' => $this->resource->note,
        ];
    }
}

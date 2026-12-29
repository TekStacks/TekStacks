<?php

namespace App\Http\Resources;

use App\Features\Feature;
use App\Models\Asset;
use App\Models\AssetMacAddress;
use Illuminate\Http\Request;

/**
 * A piece of equipment, for GET /v1/equipment and the MCP server's equipment tools. Its rack placement, ports count
 * and power appear only for a reader with network.view on a plan with Network. `custody` appears when loaded.
 * `mac_addresses` lists every MAC address, each with its label and the port it is tied to; the oldest also reads as the
 * `mac_address` spec.
 *
 * @property Asset $resource
 */
class AssetResource extends PublicResource
{
    public const OBJECT = 'asset';

    public const WITH = ['type', 'manufacturer', 'deviceModel', 'statusLabel', 'location', 'room', 'cluster', 'department', 'vendor', 'warrantyContract',
        'currentCustody.employee', 'disposalVendor', 'sanitizedBy', 'rack', 'shelf', 'macAddresses.port'];

    public const INCLUDES = ['custody' => CustodyResource::class];

    protected function fields(Request $request): array
    {
        $asset = $this->resource;

        return [
            'name' => $asset->name,
            'asset_tag' => $asset->asset_tag,
            'serial_number' => $asset->serial_number,
            'type' => $this->stub('type'),
            'make' => $this->stub('manufacturer'),
            'model' => $asset->model,
            'device_model' => $this->stub('deviceModel'),
            'status' => $this->stub('statusLabel'),
            'condition' => $this->enum($asset->condition),
            'location' => $this->stub('location'),
            'room' => $this->stub('room'),
            'cluster' => $this->stub('cluster'),
            'department' => $this->stub('department'),
            'is_loaner' => (bool) $asset->is_loaner,
            'purchased_on' => $this->date($asset->purchased_at),
            'end_of_life_on' => $this->date($asset->end_of_life_on),
            'purchase_price' => $asset->purchase_price,
            'vendor' => $this->stub('vendor'),
            'warranty_contract' => $this->stub('warrantyContract'),
            'order_number' => $asset->order_number,
            'warranty_expires_on' => $this->date($asset->warranty_expires_at),
            'specs' => (object) [...$asset->specs ?? [], ...($asset->macAddresses->isEmpty() ? [] : ['mac_address' => $asset->macAddresses->first()->formatted()])],
            'mac_addresses' => $asset->macAddresses->map(fn (AssetMacAddress $mac) => [
                'id' => $mac->public_id,
                'address' => $mac->formatted(),
                'label' => $mac->label,
                'port' => $mac->port === null ? null : self::stubFor($mac->port),
            ])->values()->all(),
            'identifiers' => (object) ($asset->identifiers ?? []),
            'custom' => (object) ($asset->custom ?? []),
            'notes' => $asset->notes,
            'holder' => $this->stub('currentCustody.employee'),
            'disposal' => $asset->disposed_at === null ? null : [
                'disposed_at' => $this->time($asset->disposed_at),
                'method' => $this->enum($asset->disposal_method),
                'reference' => $asset->disposal_reference,
                'vendor' => $this->stub('disposalVendor'),
                'sanitized_at' => $this->time($asset->data_sanitized_at),
                'sanitization_method' => $asset->data_sanitization_method,
                'sanitized_by' => $this->person('sanitizedBy'),
            ],
            'network' => $this->whenCan('network.view', fn () => [
                'rack' => $this->stub('rack'),
                'rack_u' => $asset->rack_u,
                'rack_units' => $asset->rack_units,
                'rack_depth' => $asset->rack_depth,
                'rack_face' => $asset->rack_face,
                'rack_side' => $asset->rack_side,
                'shelf' => $this->stub('shelf'),
                'rack_role' => $asset->rack_role,
                'port_count' => $asset->port_count,
                'power_watts' => $asset->power_watts,
                'power_capacity_w' => $asset->power_capacity_w,
            ], Feature::Network),
            'custody' => CustodyResource::collection($this->whenLoaded('custody')),
        ];
    }
}

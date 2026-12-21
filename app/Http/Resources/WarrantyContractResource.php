<?php

namespace App\Http\Resources;

use App\Models\WarrantyContract;
use Illuminate\Http\Request;

/**
 * A warranty or support contract covering equipment, for /v1/warranty-contracts. The equipment it covers is listed
 * from the equipment side (the warranty_contract filter).
 *
 * @property WarrantyContract $resource
 */
class WarrantyContractResource extends PublicResource
{
    public const OBJECT = 'warranty_contract';

    public const WITH = ['vendor'];

    public const COUNTS = ['assets'];

    protected function fields(Request $request): array
    {
        $contract = $this->resource;

        return [
            'name' => $contract->name,
            'vendor' => $this->stub('vendor'),
            'order_number' => $contract->order_number,
            'contract_number' => $contract->contract_number,
            'coverage' => $contract->coverage,
            'purchased_on' => $this->date($contract->purchased_at),
            'starts_on' => $this->date($contract->starts_at),
            'ends_on' => $this->date($contract->ends_at),
            'cost' => $contract->cost,
            'notes' => $contract->notes,
            'equipment_count' => $this->counted('assets'),
        ];
    }
}

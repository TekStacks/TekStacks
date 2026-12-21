<?php

namespace App\Assets;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Vendor;
use App\Models\WarrantyContract;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Adding and editing warranty contracts, and attaching equipment to one. Each needs
 * assets.update. Saving a contract carries its dates through to the equipment it covers (WarrantyContract::booted).
 */
final class WarrantyContracts
{
    /**
     * @param  array<string, mixed>  $data  the contract's fillable fields; vendor_id an integer key resolved in the tenant
     */
    public function save(?Actor $actor, ?WarrantyContract $contract, array $data): WarrantyContract
    {
        Authorize::to($actor, 'assets.update');

        $data = Arr::only($data, (new WarrantyContract)->getFillable());
        $sometimes = $contract === null ? [] : ['sometimes'];
        $starts = array_key_exists('starts_at', $data) ? $data['starts_at'] : $contract?->starts_at?->toDateString();
        Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:150'],
            'vendor_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Vendor::whereKey($value)->exists() || $fail('Pick one of the listed vendors.')],
            'order_number' => ['nullable', 'string', 'max:100'],
            'contract_number' => ['nullable', 'string', 'max:100'],
            'coverage' => ['nullable', 'string', 'max:255'],
            'purchased_at' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', ...(filled($starts) ? ['after_or_equal:'.$starts] : [])],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['vendor_id' => 'vendor', 'ends_at' => 'coverage ends', 'starts_at' => 'coverage starts'])->validate();

        $contract ??= new WarrantyContract;
        DB::transaction(fn () => $contract->fill($data)->save());

        return $contract;
    }

    /**
     * Puts equipment under a contract. Disposed equipment is final and is skipped; equipment of another client is
     * refused by the asset itself.
     *
     * @param  iterable<Asset>  $assets
     * @return int how many were attached
     */
    public function attach(?Actor $actor, WarrantyContract $contract, iterable $assets): int
    {
        Authorize::to($actor, 'assets.update');

        return DB::transaction(fn () => collect($assets)->reject(fn (Asset $asset) => $asset->isDisposed())
            ->each(fn (Asset $asset) => $asset->update(['warranty_contract_id' => $contract->getKey()]))
            ->count());
    }
}

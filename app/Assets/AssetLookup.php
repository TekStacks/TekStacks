<?php

namespace App\Assets;

use App\Models\Asset;
use App\Models\AssetMacAddress;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a scan or a typed code finds. Scanners act as keyboards, so the code
 * arrives as typed text. Asset tag first, then serial number, then a Dell
 * express service code turned back into its service tag (the serial), then a
 * MAC address in any format against every MAC the equipment has. The
 * current organization first, then the rest of the tenant (an MSP scanning a
 * client's laptop from anywhere).
 */
class AssetLookup
{
    public function find(string $code): Collection
    {
        $code = trim($code);

        if ($code === '') {
            return new Collection;
        }

        $searches = [['asset_tag', $code], ['serial_number', $code]];

        if ($serviceTag = ExpressServiceCode::toServiceTag($code)) {
            $searches[] = ['serial_number', $serviceTag];
        }

        if ($digits = MacAddress::digits($code)) {
            $searches[] = ['id', AssetMacAddress::withoutGlobalScope(OrganizationScope::class)->where('address', $digits)->select('asset_id')];
        }

        foreach ($searches as [$column, $value]) {
            $match = fn (Builder $query) => $value instanceof Builder ? $query->whereIn($column, $value) : $query->where($column, $value);
            $here = $match(Asset::query())->get();

            if ($here->isNotEmpty()) {
                return $here;
            }

            $tenantWide = $match(Asset::withoutGlobalScope(OrganizationScope::class))->get();

            if ($tenantWide->isNotEmpty()) {
                return $tenantWide;
            }
        }

        return new Collection;
    }
}

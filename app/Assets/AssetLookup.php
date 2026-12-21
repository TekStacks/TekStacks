<?php

namespace App\Assets;

use App\Models\Asset;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a scan or a typed code finds. Scanners act as keyboards, so the code
 * arrives as typed text. Asset tag first, then serial number, then a Dell
 * express service code turned back into its service tag (the serial), then a
 * MAC address in any format against the stored `mac_address` spec. The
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

        if ($mac = MacAddress::normalize($code)) {
            $searches[] = [DB::raw(MacAddress::storedDigitsSql()), str_replace(':', '', $mac)];
        }

        foreach ($searches as [$column, $value]) {
            $here = Asset::where($column, $value)->get();

            if ($here->isNotEmpty()) {
                return $here;
            }

            $tenantWide = Asset::withoutGlobalScope(OrganizationScope::class)->where($column, $value)->get();

            if ($tenantWide->isNotEmpty()) {
                return $tenantWide;
            }
        }

        return new Collection;
    }
}

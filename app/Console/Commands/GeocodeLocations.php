<?php

namespace App\Console\Commands;

use App\Jobs\GeocodeLocation;
use App\Maps\MapProvider;
use App\Models\Location;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;

/**
 * Queues a coordinate lookup for every location with an address, no coordinates, and no lookup yet: those from before
 * the street map, and any whose lookup could not reach the map provider. Runs hourly and on every deploy; a location that already
 * has coordinates, or whose address could not be found, is never looked up again until its address changes. Does
 * nothing without a map provider.
 */
class GeocodeLocations extends Command
{
    protected $signature = 'locations:geocode {--limit=500 : At most this many per run}';

    protected $description = 'Look up the coordinates of locations whose address has not been looked up';

    public function handle(MapProvider $maps): int
    {
        if (! $maps->enabled()) {
            $this->line('A map provider is not set up; nothing to do.');

            return self::SUCCESS;
        }

        $queued = 0;
        Location::withoutGlobalScope(TenantScope::class)->withoutGlobalScope(OrganizationScope::class)
            ->whereNull('latitude')->whereNull('geocoded_at')->where(fn ($q) => $q->whereNotNull('address_line1')->orWhereNotNull('city'))
            ->orderBy('id')->limit((int) $this->option('limit'))
            ->each(function (Location $location) use (&$queued) {
                GeocodeLocation::dispatch($location->tenant_id, $location->getKey());
                $queued++;
            });

        $this->info("{$queued} queued.");

        return self::SUCCESS;
    }
}

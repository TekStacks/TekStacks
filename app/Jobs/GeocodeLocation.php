<?php

namespace App\Jobs;

use App\Maps\MapProvider;
use App\Models\Location;
use App\Models\Tenant;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Looks up a location's coordinates from its address with the map provider and keeps them on the location for the
 * street map. Coordinates entered by hand are never replaced. An address Amazon cannot find is marked looked up with no coordinates, so it shows as not placed and is
 * not asked about again until the address changes. When Amazon cannot be reached the job tries again, and
 * locations:geocode picks up any still waiting.
 */
class GeocodeLocation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(public readonly int $tenantId, public readonly int $locationId) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->locationId}";
    }

    public function handle(Tenancy $tenancy, MapProvider $maps): void
    {
        $tenant = Tenant::find($this->tenantId);
        if ($tenant === null || ! $maps->enabled()) {
            return;
        }

        $tenancy->run($tenant, function () use ($maps) {
            $location = Location::withoutGlobalScope(OrganizationScope::class)->find($this->locationId);
            if ($location === null || ! $location->hasAddress() || $location->geocoded_at !== null || $location->coordinates_by_hand) {
                return;
            }

            $address = $location->lookupQuery();
            [$latitude, $longitude] = $maps->geocode($address) ?? [null, null];

            // Only if the address is still the one looked up (a later edit has its own job) and no one entered coordinates meanwhile.
            $fresh = $location->fresh();
            if ($fresh->lookupQuery() === $address && ! $fresh->coordinates_by_hand) {
                $location->forceFill(['latitude' => $latitude, 'longitude' => $longitude, 'geocoded_at' => now()])->save();
            }
        });
    }
}

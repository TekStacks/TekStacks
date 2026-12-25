<?php

namespace App\Imports;

use App\Models\Subnet;
use App\Network\Cidr;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Subnets as a row carries them, matched by their network at their location. A subnet on a VLAN is where its VLAN is,
 * and keeps its VLAN: a row never gives it locations of its own.
 */
final class IncomingSubnets extends IncomingPlacedRecords
{
    public const KEY = 'network';

    protected static function model(): string
    {
        return Subnet::class;
    }

    /** A network as a subnet stores it, such as 10.0.5.0/24 for 10.0.5.7/24, or as given when it is no network. */
    public static function network(string $network): string
    {
        return rescue(fn () => (string) Cidr::parse($network), $network, false);
    }

    protected static function stored(string $key): string
    {
        return self::network($key);
    }

    /**
     * Narrows a query to subnets at the location, by their VLAN's locations or their own.
     *
     * @param  Builder<Model>  $query
     */
    public static function whereAt(Builder $query, int $location): void
    {
        $query->where(fn (Builder $q) => $q->whereHas('locations', fn (Builder $l) => $l->whereKey($location))
            ->orWhereHas('vlan.locations', fn (Builder $l) => $l->whereKey($location)));
    }

    /**
     * Narrows a query to subnets at every location: on no VLAN with no locations, or on a VLAN at every location.
     *
     * @param  Builder<Model>  $query
     */
    protected static function whereEverywhere(Builder $query): void
    {
        $query->whereDoesntHave('locations')->where(fn (Builder $q) => $q->whereNull('vlan_id')->orWhereDoesntHave('vlan.locations'));
    }

    /** @return list<string> the names of the subnet's locations, its VLAN's when it is on one */
    protected static function locationNames(Model $record): array
    {
        /** @var Subnet $record */
        return $record->effectiveLocations()->pluck('name')->all();
    }

    /**
     * A row's values as the subnet write class takes them: its location as the one it is at, left out for a subnet on
     * a VLAN.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        if ($record?->getAttribute('vlan_id') !== null) {
            unset($values['location']);
        }

        return parent::toWrite($values, $record);
    }
}

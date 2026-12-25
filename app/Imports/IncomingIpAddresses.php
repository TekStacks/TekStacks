<?php

namespace App\Imports;

use App\Models\IpAddress;
use App\Models\Location;
use App\Models\Subnet;
use App\Network\Cidr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * IP addresses as a row carries them: their subnet by its network and location and their kind by key or name. An
 * address is used once per subnet. The subnets a row can mean are the smallest that hold the address, narrowed to the
 * network and location it names: it matches the address one of them records, and a new address goes in the only one.
 * A subnet is never proposed: an address no subnet holds, or that several could mean, waits until the row says which.
 */
final class IncomingIpAddresses extends IncomingRecords
{
    public const CHOICES = ['kind' => IpAddress::KINDS];

    /**
     * The source's own id for the address a row names, with the subnet and location it names.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        return isset($values['address']) ? ['address' => "address:{$values['address']}".(isset($values['subnet']) ? " in {$values['subnet']}" : '')
            .(isset($values['location']) ? " at {$values['location']}" : '')] : [];
    }

    /**
     * The address recorded in the one subnet the row can mean that records it, and the field it matched on.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?IpAddress, 1: ?string}
     */
    public static function matching(array $values): array
    {
        $packed = Cidr::pack($values['address'] ?? '');
        $ips = $packed === null ? collect() : IpAddress::query()->whereIn('subnet_id', self::subnets($values, $packed)->modelKeys())->where('packed', $packed)->get();

        return $ips->count() === 1 ? [$ips->first(), 'address'] : [null, null];
    }

    /** The address's value for a field, as text: its subnet as its network, and its subnet's locations by name. */
    public static function current(Model $record, string $field): ?string
    {
        /** @var IpAddress $record */
        return match ($field) {
            'subnet' => $record->subnet?->network,
            'location' => ($names = $record->subnet?->effectiveLocations()->pluck('name')->all() ?? []) === [] ? null : implode(', ', $names),
            default => parent::current($record, $field),
        };
    }

    /**
     * Whether a row's value says what the address already holds: its subnet's network written any way that parses to
     * it, or one of its subnet's locations in any letter case.
     */
    public static function same(string $field, ?string $old, string $new): bool
    {
        return match ($field) {
            'subnet' => $old !== null && $old === IncomingSubnets::network($new),
            // A matched address is in a subnet at the location the row names, so the location is never a change to it.
            'location' => $old !== null,
            default => parent::same($field, $old, $new),
        };
    }

    /**
     * A row's values as the subnet write class takes them: a new address in the one subnet the row can mean.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when no subnet the row can mean holds the address, or several do
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        if ($record === null) {
            $address = (string) ($values['address'] ?? '');
            $packed = Cidr::pack($address);
            $subnets = $packed === null ? collect() : self::subnets($values, $packed);
            $values['subnet_id'] = match (true) {
                $subnets->count() > 1 => throw ValidationException::withMessages(['location' => "Several subnets hold {$address}. Name the subnet's location in a Location column, then import it again."]),
                $subnets->isEmpty() => throw ValidationException::withMessages(['subnet' => isset($values['subnet']) || isset($values['location'])
                    ? "No subnet the row names holds {$address}. Add it, then apply this again."
                    : "No subnet holds {$address}. Add its subnet, then apply this again."]),
                default => $subnets->first()->getKey(),
            };
        }
        unset($values['subnet'], $values['location']);

        return $values;
    }

    /**
     * The smallest subnets that hold the address, among those with the network and at the location the row names.
     *
     * @param  array<string, ?string>  $values
     * @return Collection<int, Subnet>
     */
    private static function subnets(array $values, string $packed): Collection
    {
        $query = Subnet::query()->where('version', strlen($packed) === 4 ? 4 : 6)->where('range_start', '<=', $packed)->where('range_end', '>=', $packed);
        if (isset($values['subnet'])) {
            $query->where('network', IncomingSubnets::network($values['subnet']));
        }
        if (isset($values['location'])) {
            $location = Location::query()->where('name', $values['location'])->value('id');
            if ($location === null) {
                return new Collection;
            }
            IncomingSubnets::whereAt($query, $location);
        }
        $holding = $query->get();

        return $holding->where('prefix', $holding->max('prefix'))->values();
    }
}

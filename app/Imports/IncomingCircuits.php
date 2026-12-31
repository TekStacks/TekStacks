<?php

namespace App\Imports;

use App\Models\Circuit;
use App\Models\PrivateNetwork;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Circuits as a row carries them: their provider, private network and the locations of their ends by name, their type,
 * status and internet service by key or name, owned as yes or no, their dates as days and their cost as a number. A
 * private network is matched in the client and never proposed; None takes a circuit off the one it is on.
 */
final class IncomingCircuits extends IncomingRecords
{
    public const LISTS = ['vendor' => ['vendors', 'vendor_id'], 'a_location' => ['locations', 'a_location_id'], 'z_location' => ['locations', 'z_location_id']];

    public const CHOICES = ['kind' => Circuit::KINDS, 'status' => Circuit::STATUSES, 'internet_service' => Circuit::INTERNET_SERVICES, 'owned' => ['1' => 'Yes', '0' => 'No']];

    public const DATES = ['planned_install_on', 'installed_on', 'disconnected_on'];

    public const NUMBERS = ['monthly_cost'];

    /** What a row gives as its private network to take a circuit off the one it is on. */
    private const NO_NETWORK = 'None';

    /** The fields that come with a provider, which an owned circuit has none of, as its refusal words them. */
    private const FROM_PROVIDER = ['vendor' => 'provider', 'support_phone' => 'support phone', 'account_number' => 'account number', 'monthly_cost' => 'monthly cost'];

    /**
     * A row's values as every record type reads them, with VPLS and Dedicated also known by either half of their names,
     * and owned by any word a checkbox takes.
     */
    public static function clean(array $values): array
    {
        if (in_array(mb_strtolower($values['kind'] ?? ''), ['vpls', 'metro ethernet'], true)) {
            $values['kind'] = 'vpls';
        }
        if (in_array(mb_strtolower($values['internet_service'] ?? ''), ['dedicated', 'dia'], true)) {
            $values['internet_service'] = 'dedicated';
        }
        if (isset($values['owned'])) {
            $values['owned'] = Intake::checkbox($values['owned']);
        }

        return parent::clean($values);
    }

    /** The circuit's value for a field, as text: its private network by name, and whether it is owned as 1 or 0. */
    public static function current(Model $record, string $field): ?string
    {
        return match ($field) {
            'private_network' => PrivateNetwork::withoutGlobalScope(OrganizationScope::class)->whereKey($record->getAttribute('private_network_id'))->value('name'),
            'owned' => $record->getAttribute('owned') ? '1' : '0',
            default => parent::current($record, $field),
        };
    }

    /** Whether a row's value says what the circuit already holds: its private network in any letter case, or None for none. */
    public static function same(string $field, ?string $old, string $new): bool
    {
        if ($field !== 'private_network') {
            return parent::same($field, $old, $new);
        }

        return $old === null ? self::isNoNetwork($new) : mb_strtolower($old) === mb_strtolower($new);
    }

    /**
     * A row's values as the circuit write class takes them: its private network by its key, and None as none.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when the client has no private network with the name, or a list lacks a name
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        if (array_key_exists('private_network', $values)) {
            $name = $values['private_network'];
            $values['private_network_id'] = $name === null || self::isNoNetwork($name) ? null
                : (self::network($name) ?? throw ValidationException::withMessages(['private_network' => self::unknownNetwork($name)]))->getKey();
            unset($values['private_network']);
        }

        return parent::toWrite($values, $record);
    }

    /**
     * Why the circuit would be refused, or lose a value the row gives, once the changes are written, by the field to
     * correct: an end or provider it needs and lacks, a private network the client lacks or of another type, one beside a
     * second location, and what an owned circuit, its type or its status does not take. A value the row repeats from the
     * circuit counts as given.
     *
     * @param  array<string, array{old: ?string, new: ?string}>  $changes
     * @param  array<string, string>  $values  every value the row gives
     * @return array<string, string>
     */
    public static function missing(array $changes, ?Circuit $circuit, array $values): array
    {
        $repeated = $circuit === null ? [] : array_filter($values, fn (string $value, string $field) => RecordTypes::same('circuits', $field, self::current($circuit, $field), $value), ARRAY_FILTER_USE_BOTH);
        $given = [...$repeated, ...array_filter(array_map(fn (array $change) => $change['new'], $changes), fn (?string $new) => $new !== null)];
        $kind = $given['kind'] ?? $circuit?->kind;
        if (! isset(Circuit::KINDS[$kind ?? ''])) {
            return $circuit === null ? self::providerRefusal($given, null, []) : [];
        }
        $lost = $circuit === null ? [] : Circuit::fieldsLost($circuit->kind, $kind);
        $ends = array_values(array_filter(['a', 'z'], fn (string $end) => ! in_array("{$end}_location_id", $lost, true)
            && (isset($given["{$end}_location"]) || $circuit?->endLocation($end) !== null)));
        $missing = Circuit::missingEnds($kind, $ends);

        return [...array_combine(array_map(fn (string $end) => "{$end}_location", array_keys($missing)), $missing),
            ...(isset($given['z_location']) && in_array('z_location_id', $lost, true) ? ['z_location' => Circuit::KINDS[$kind].' circuits have no To location.'] : []),
            ...self::networkRefusal($given, $circuit, $kind, $lost), ...self::ownedRefusals($given, $circuit, $kind, $lost),
            ...(isset($given['internet_service']) && $kind !== 'internet' ? ['internet_service' => Circuit::ONLY_INTERNET_HAS_SERVICE] : []),
            ...(isset($given['disconnected_on']) && ($given['status'] ?? $circuit?->status) !== 'disconnected'
                ? ['disconnected_on' => 'Only a disconnected circuit has a disconnected date. Set Status to Disconnected, or clear this date.'] : [])];
    }

    /**
     * Why the circuit cannot be on the private network it would be on, by the field to correct.
     *
     * @param  array<string, string>  $given  the values the row gives, repeated ones included
     * @param  list<string>  $lost  the columns a change of type clears
     * @return array<string, string>
     */
    private static function networkRefusal(array $given, ?Circuit $circuit, string $kind, array $lost): array
    {
        $name = $given['private_network'] ?? null;
        if ($name !== null && ! self::isNoNetwork($name)) {
            $network = self::network($name);
            $refusal = $network === null ? self::unknownNetwork($name) : $network->refuses($kind);
            if ($refusal !== null) {
                return ['private_network' => $refusal];
            }
            if (isset($given['z_location'])) {
                return ['z_location' => 'A circuit has a private network or a second location, not both.'];
            }
            $far = $circuit === null || in_array('z_location_id', $lost, true) ? null : ($circuit->endLocation('z')?->name ?? $circuit->zAsset?->networkName());

            return $far === null ? [] : ['private_network' => "It runs to {$far}, and a circuit has a private network or a second location, not both."];
        }
        $on = $name !== null || $circuit === null || in_array('private_network_id', $lost, true) ? null : self::current($circuit, 'private_network');

        return $on === null || ! isset($given['z_location']) ? []
            : ['private_network' => "It is on {$on}, and a circuit has a private network or a second location, not both. Enter ".self::NO_NETWORK.' to take it off.'];
    }

    /**
     * Why the circuit cannot be owned with what the row gives it, or needs a provider, by the field to correct.
     *
     * @param  array<string, string>  $given  the values the row gives, repeated ones included
     * @param  list<string>  $lost  the columns a change of type clears
     * @return array<string, string>
     */
    private static function ownedRefusals(array $given, ?Circuit $circuit, string $kind, array $lost): array
    {
        if (! self::ownedAfter($given, $circuit, $lost)) {
            return self::providerRefusal($given, $circuit, $lost);
        }
        if (! in_array($kind, Circuit::OWNABLE, true)) {
            return ['owned' => Circuit::ONLY_OWNABLE];
        }

        return array_map(fn (string $what) => "A circuit you own has no {$what}.", array_intersect_key(self::FROM_PROVIDER, $given));
    }

    /**
     * Why a new circuit, or one no longer owned, lacks a provider.
     *
     * @param  array<string, string>  $given  the values the row gives, repeated ones included
     * @param  list<string>  $lost  the columns a change of type clears
     * @return array<string, string>
     */
    private static function providerRefusal(array $given, ?Circuit $circuit, array $lost): array
    {
        return isset($given['vendor']) || self::ownedAfter($given, $circuit, $lost) || ($circuit !== null && ! $circuit->owned) ? []
            : ['vendor' => 'A circuit you do not own needs a provider.'];
    }

    /**
     * Whether the circuit is owned once the row is written.
     *
     * @param  array<string, string>  $given  the values the row gives, repeated ones included
     * @param  list<string>  $lost  the columns a change of type clears
     */
    private static function ownedAfter(array $given, ?Circuit $circuit, array $lost): bool
    {
        return isset($given['owned']) ? $given['owned'] === '1' : (bool) $circuit?->owned && ! in_array('owned', $lost, true);
    }

    /**
     * What the last write changed that the row does not name, as a change of type, status or owner clears.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, array{old: ?string, new: ?string}>
     */
    public static function cleared(Circuit $circuit, array $values): array
    {
        $before = (clone $circuit)->setRawAttributes([...$circuit->getAttributes(), ...$circuit->getPrevious()]);
        $cleared = [];
        foreach (array_diff(array_keys(RecordTypes::updateFields('circuits')), array_keys($values)) as $field) {
            [$old, $new] = [self::current($before, $field), self::current($circuit, $field)];
            if ($old !== $new) {
                $cleared[$field] = ['old' => $old, 'new' => $new];
            }
        }

        return $cleared;
    }

    /** The client's private network with the name, or null. */
    private static function network(string $name): ?PrivateNetwork
    {
        return PrivateNetwork::query()->where('name', $name)->first();
    }

    private static function isNoNetwork(string $name): bool
    {
        return mb_strtolower($name) === mb_strtolower(self::NO_NETWORK);
    }

    private static function unknownNetwork(string $name): string
    {
        return "No private network is named \"{$name}\". Correct the name, or add it under Private networks and import the file again.";
    }
}

<?php

namespace App\Imports;

use App\Models\Asset;
use App\Models\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Cables as a row carries them: the equipment at each end by serial number, asset tag or name, the port at each end,
 * the cable's type, color and length unit by key or name, and its length as a number. A cable is matched by both ends
 * together, either way round, and is only ever added: a cable already recorded is left as it is. Equipment is never
 * proposed, so a cable naming equipment not recorded waits with the reason until it is.
 */
final class IncomingConnections extends IncomingRecords
{
    public const CHOICES = ['cable_type' => Connection::CABLE_TYPES, 'cable_color' => Connection::CABLE_COLORS, 'cable_length_unit' => Connection::LENGTH_UNITS];

    public const NUMBERS = ['cable_length'];

    /**
     * The source's own id for the cable a row names, by both its ends.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        return isset($values['a_equipment'], $values['z_equipment'])
            ? ['a_equipment' => "cable:{$values['a_equipment']} ".($values['a_port'] ?? '')." to {$values['z_equipment']} ".($values['z_port'] ?? '')] : [];
    }

    /**
     * The cable between the row's two ends, either way round, and the field it matched on.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?Connection, 1: ?string}
     */
    public static function matching(array $values): array
    {
        $a = isset($values['a_equipment']) ? self::equipment($values['a_equipment'], $reason) : null;
        $z = isset($values['z_equipment']) ? self::equipment($values['z_equipment'], $reason) : null;
        if ($a === null || $z === null) {
            return [null, null];
        }
        $end = fn (Builder $q, string $end, Asset $asset, ?string $port) => $q->where("{$end}_asset_id", $asset->getKey())
            ->where(fn (Builder $q) => $port === null ? $q->whereNull("{$end}_port")->orWhere("{$end}_port", '') : $q->where("{$end}_port", $port));
        $connection = Connection::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $end($end($q, 'a', $a, $values['a_port'] ?? null), 'z', $z, $values['z_port'] ?? null))
            ->orWhere(fn (Builder $q) => $end($end($q, 'z', $a, $values['a_port'] ?? null), 'a', $z, $values['z_port'] ?? null)))->first();

        return [$connection, $connection === null ? null : 'a_equipment'];
    }

    /**
     * A row's values as the cable write class takes them: the equipment at each end by its key. A new cable already
     * recorded between the same ports, as one row of a file naming it from each end does, is refused.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when the equipment at an end cannot be told, or the cable is already recorded
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        if ($record === null && self::matching(array_filter($values, fn ($value) => $value !== null))[0] !== null) {
            throw ValidationException::withMessages(['a_equipment' => 'This cable is already recorded. Reject this update.']);
        }
        foreach (['a', 'z'] as $end) {
            $name = (string) ($values["{$end}_equipment"] ?? '');
            $values["{$end}_asset_id"] = self::equipment($name, $reason)?->getKey() ?? throw ValidationException::withMessages(["{$end}_equipment" => $reason]);
            unset($values["{$end}_equipment"]);
        }

        return $values;
    }

    /**
     * The equipment with the serial number, else the asset tag, else the only one with the name, or null.
     *
     * @param  string|null  $reason  set to why there is none
     */
    private static function equipment(string $value, ?string &$reason = null): ?Asset
    {
        $asset = self::equipmentBySerialOrTag($value);
        if ($asset !== null) {
            return $asset;
        }
        $named = Asset::query()->where('name', $value)->limit(2)->get();
        $reason = $named->count() > 1 ? "Several pieces of equipment are named \"{$value}\". Use the serial number or asset tag, and import the row again."
            : "No equipment has the serial number, asset tag or name \"{$value}\". Add or import it, then apply this again.";

        return $named->count() === 1 ? $named->first() : null;
    }
}

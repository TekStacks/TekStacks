<?php

namespace App\Assets;

/**
 * A MAC address as people type or scan it: 12 hex digits in any case, with or
 * without `:`, `-`, `.` or spaces between them. Stored as its 12 digits uppercase, shown with colons.
 */
final class MacAddress
{
    /** The address as `AA:BB:CC:DD:EE:FF`, or null when the value is not a MAC address. */
    public static function normalize(?string $value): ?string
    {
        $digits = self::digits($value);

        return $digits === null ? null : self::format($digits);
    }

    /** The address as its 12 uppercase digits, as it is stored, or null when the value is not a MAC address. */
    public static function digits(?string $value): ?string
    {
        $digits = strtoupper(str_replace([':', '-', '.', ' '], '', trim((string) $value)));

        return preg_match('/^[0-9A-F]{12}$/', $digits) === 1 ? $digits : null;
    }

    /** Stored digits as `AA:BB:CC:DD:EE:FF`. */
    public static function format(string $digits): string
    {
        return implode(':', str_split($digits, 2));
    }
}

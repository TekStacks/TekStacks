<?php

namespace App\Assets;

/**
 * A MAC address as people type or scan it: 12 hex digits in any case, with or
 * without `:`, `-`, `.` or spaces between them. Stored and shown uppercase with colons.
 */
final class MacAddress
{
    /** The address as `AA:BB:CC:DD:EE:FF`, or null when the value is not a MAC address. */
    public static function normalize(?string $value): ?string
    {
        $digits = strtoupper(str_replace([':', '-', '.', ' '], '', trim((string) $value)));

        if (preg_match('/^[0-9A-F]{12}$/', $digits) !== 1) {
            return null;
        }

        return implode(':', str_split($digits, 2));
    }

    /**
     * The SQL for a stored `mac_address` spec as its 12 uppercase digits, whatever separators or case it was saved
     * with, to compare against an address without its colons.
     */
    public static function storedDigitsSql(): string
    {
        $value = "JSON_UNQUOTE(JSON_EXTRACT(specs, '$.mac_address'))";
        foreach ([':', '-', '.', ' '] as $separator) {
            $value = "REPLACE({$value}, '{$separator}', '')";
        }

        return "UPPER({$value})";
    }
}

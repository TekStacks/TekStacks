<?php

namespace App\Support;

/**
 * A CSV cell that a spreadsheet will not run: text starting with = + @ or a tab or return, or a minus that does not
 * start a number, gets a leading apostrophe, which spreadsheets show as text. Numbers, including negative ones, are
 * left alone.
 */
final class CsvCell
{
    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^(?:[=+@\t\r]|-(?![\d.]))/', $value) ? "'".$value : $value;
    }

    /** @param  array<int|string, mixed>  $row @return list<mixed> */
    public static function row(array $row): array
    {
        return array_map(self::safe(...), array_values($row));
    }
}

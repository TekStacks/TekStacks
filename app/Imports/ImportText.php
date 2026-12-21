<?php

namespace App\Imports;

final class ImportText
{
    /** A cell as a form would send it: the export's spreadsheet apostrophe undone, hidden characters removed, empty as null. */
    public static function cell(string $raw): ?string
    {
        $text = self::clean(preg_replace('/^\'(?=[=+@\t\r]|-(?![\d.]))/', '', $raw));

        return $text === '' ? null : $text;
    }

    /**
     * @return array<mixed>|null
     *
     * @throws CellRefused
     */
    public static function json(?string $text, string $column): ?array
    {
        if ($text === null) {
            return null;
        }
        $decoded = json_decode($text, true, 32);
        if (! is_array($decoded)) {
            throw new CellRefused("{$column} is not valid JSON.");
        }

        return self::cleanAll($decoded);
    }

    /** Valid UTF-8, without control characters other than tab and line breaks, or the ones that reorder text. */
    private static function clean(string $text): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', mb_scrub($text, 'UTF-8'));
    }

    private static function cleanAll(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::clean($value);
        }
        if (is_array($value)) {
            $clean = [];
            foreach ($value as $key => $item) {
                $clean[is_string($key) ? self::clean($key) : $key] = self::cleanAll($item);
            }

            return $clean;
        }

        return $value;
    }
}

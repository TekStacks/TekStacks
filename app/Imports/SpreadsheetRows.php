<?php

namespace App\Imports;

use Generator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads a CSV with a header row one row at a time, and holds it to a cap on its data rows. An Excel workbook is refused
 * with how to save it as CSV. Blank rows do not count.
 */
class SpreadsheetRows
{
    /** Why an Excel workbook is refused, and what to do instead. */
    public const EXCEL = 'The file is an Excel workbook. In Excel, save it as CSV UTF-8 and import that file.';

    /**
     * The message refusing the file when it cannot be read or has more data rows than the cap, or null when it fits.
     *
     * @param  string  $import  a key under import.spreadsheet_rows
     */
    public static function refusal(string $path, string $import): ?string
    {
        $cap = (int) config('import.spreadsheet_rows.'.$import);

        try {
            $rows = self::count($path, $cap + 1);
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        return $rows > $cap ? 'The file has more than the '.Number::format($cap).' '.Str::plural('row', $cap).' an import accepts.' : null;
    }

    /**
     * The data rows in the file, counting no further than $limit.
     *
     * @throws ValidationException when the file is an Excel workbook
     */
    public static function count(string $path, int $limit = PHP_INT_MAX): int
    {
        $rows = -1;
        foreach (self::read($path) as $cells) {
            if ($rows === -1 || array_filter($cells, filled(...)) !== []) {
                $rows++;
            }
            if ($rows >= $limit) {
                break;
            }
        }

        return max($rows, 0);
    }

    /**
     * Each row's cells, keyed by its line in the file, the header row first. Blank rows are included.
     *
     * @return Generator<int, list<string>>
     *
     * @throws ValidationException when the file is an Excel workbook
     */
    public static function read(string $path): Generator
    {
        $handle = fopen($path, 'r');

        try {
            if (in_array((string) fread($handle, 4), ["PK\x03\x04", "\xD0\xCF\x11\xE0"], true)) {
                throw ValidationException::withMessages(['file' => self::EXCEL]);
            }
            rewind($handle);

            $line = 0;
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                yield $line => $row === [null] ? [] : array_map(fn ($cell) => (string) $cell, $row);
            }
        } finally {
            fclose($handle);
        }
    }
}

<?php

namespace App\Imports;

use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Holds a CSV with a header row to a cap on its data rows. Blank rows do not count.
 */
class SpreadsheetRows
{
    /**
     * The message refusing the file when it has more data rows than the cap, or null when it fits.
     *
     * @param  string  $import  a key under import.spreadsheet_rows
     */
    public static function refusal(string $path, string $import): ?string
    {
        $cap = (int) config('import.spreadsheet_rows.'.$import);
        $handle = fopen($path, 'r');
        fgetcsv($handle);
        $rows = 0;

        while ($rows <= $cap && ($row = fgetcsv($handle)) !== false) {
            if ($row !== [null] && array_filter($row, filled(...)) !== []) {
                $rows++;
            }
        }

        fclose($handle);

        return $rows > $cap ? 'The file has more than the '.Number::format($cap).' '.Str::plural('row', $cap).' an import accepts.' : null;
    }
}

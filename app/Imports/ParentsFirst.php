<?php

namespace App\Imports;

use Closure;
use Generator;

/**
 * Reads an import file's rows so each comes after the row it names as its parent.
 */
final class ParentsFirst
{
    /** The longest a public id can be: a prefix of up to four letters, an underscore and ten characters. */
    private const ID_LENGTH = 15;

    /**
     * The file's rows keyed by row number, each after the row it names as its parent, so a record is written under its
     * parent. Rows otherwise keep the file's order; a row whose parents form a loop comes last.
     *
     * @param  resource  $in  positioned after the header row
     * @param  Closure(int): void  $counted  called with each row number as it is read, before any row is returned
     * @return Generator<int, list<?string>>
     */
    public static function rows($in, int $idColumn, int $parentColumn, Closure $counted): Generator
    {
        $rows = [];
        $row = 1;
        $offset = ftell($in);
        while (($cells = fgetcsv($in, null, ',', '"', '')) !== false) {
            $row++;
            $counted($row);
            if ($cells !== [null]) {
                $rows[$row] = [$offset, self::id($cells[$idColumn] ?? null), self::id($cells[$parentColumn] ?? null)];
            }
            $offset = ftell($in);
        }

        $ids = [];
        foreach ($rows as [, $id]) {
            $ids[$id] = true;
        }
        $order = [];
        $written = [];
        $waiting = [];
        foreach ($rows as $row => [, $id, $parent]) {
            if ($parent !== '' && isset($ids[$parent]) && ! isset($written[$parent])) {
                $waiting[$parent][] = $row;

                continue;
            }
            // A stack, newest released row on top, so each row's children follow it in file order.
            $next = [$row];
            while ($next !== []) {
                $at = array_pop($next);
                $order[] = $at;
                $released = $rows[$at][1];
                if ($released !== '' && ! isset($written[$released])) {
                    $written[$released] = true;
                    array_push($next, ...array_reverse($waiting[$released] ?? []));
                    unset($waiting[$released]);
                }
            }
        }
        $looped = array_merge(...array_values($waiting));
        sort($looped);

        foreach ([...$order, ...$looped] as $row) {
            fseek($in, $rows[$row][0]);
            yield $row => fgetcsv($in, null, ',', '"', '');
        }
    }

    /**
     * The cell as an id to order by, or empty when it is too long to be a public id, so the file's long cells are not
     * held while its rows are ordered.
     */
    private static function id(?string $cell): string
    {
        return $cell === null || strlen($cell) > self::ID_LENGTH ? '' : $cell;
    }
}

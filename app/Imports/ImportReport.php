<?php

namespace App\Imports;

use App\Models\Tenant;

/**
 * Every string in it is safe to show, but whatever shows it still escapes it: table and column names come from the
 * archive, checked against this TekStacks' own.
 */
final class ImportReport
{
    /** The new company, once the import has finished. */
    public ?Tenant $tenant = null;

    /** @var array<string, int> rows written, by table */
    public array $imported = [];

    /** @var list<array{table: string, row: int, reason: string}> */
    public array $refused = [];

    /** @var array<string, string> tables left out, with why: Cloud only, or set up again for the new company */
    public array $skipped = [];

    /** @var array<string, list<string>> columns left out, by table */
    public array $ignoredColumns = [];

    /** @var array<string, array<string, int>> links left empty because they named no record in this export, by table and column */
    public array $emptied = [];

    /** Whether the export left out former records: people who left, disposed equipment, and archived records. */
    public bool $formerLeftOut = false;

    /** @var array<string, array<string, int>> rows not brought in, by table and why */
    public array $leftOut = [];

    public function refuse(string $table, int $row, string $reason): void
    {
        $this->refused[] = ['table' => $table, 'row' => $row, 'reason' => $reason];
    }

    public function ignore(string $table, string $column): void
    {
        if (! in_array($column, $this->ignoredColumns[$table] ?? [], true)) {
            $this->ignoredColumns[$table][] = $column;
        }
    }

    public function empty(string $table, string $column): void
    {
        $this->emptied[$table][$column] = ($this->emptied[$table][$column] ?? 0) + 1;
    }

    /** Counts links the export wrote empty. */
    public function emptied(string $table, string $column, int $count): void
    {
        $this->emptied[$table][$column] = ($this->emptied[$table][$column] ?? 0) + $count;
    }

    public function leaveOut(string $table, string $reason): void
    {
        $this->leftOut[$table][$reason] = ($this->leftOut[$table][$reason] ?? 0) + 1;
    }

    /** @return array{imported: array<string, int>, refused: list<array{table: string, row: int, reason: string}>, skipped: array<string, string>, ignored_columns: array<string, list<string>>, emptied: array<string, array<string, int>>, left_out: array<string, array<string, int>>, former_left_out: bool} */
    public function toArray(): array
    {
        return ['imported' => $this->imported, 'refused' => $this->refused, 'skipped' => $this->skipped,
            'ignored_columns' => $this->ignoredColumns, 'emptied' => $this->emptied, 'left_out' => $this->leftOut,
            'former_left_out' => $this->formerLeftOut];
    }
}

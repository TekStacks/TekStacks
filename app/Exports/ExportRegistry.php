<?php

namespace App\Exports;

use App\Models\Tenant;
use Closure;

/**
 * Tables a package keeps out of the company export, such as its sign in or verification machinery, and the lines it
 * adds to the export's README. A package adds them from its service provider's boot():
 *
 *     $this->app->make(ExportRegistry::class)->skip('widget_tokens')
 *         ->readme(fn (Tenant $tenant, array $tables) => in_array('widgets', $tables, true) ? "Widgets are in widgets.csv.\n" : '');
 *
 * A package also declares which rows of its tables are former records, for an export that leaves them out:
 *
 *     $registry->former('widgets', 'archived_at')->notFormer('widgets.closed_at')->keeps('gizmos.widget_id');
 *
 * A section is read from the export's own company, never the tenancy, since the export runs in a queued job.
 *
 * @api
 */
final class ExportRegistry
{
    /** @var list<string> */
    private array $skipped = [];

    /** @var list<Closure(Tenant, list<string>): string> */
    private array $readme = [];

    /** @var array<string, string|array{0: string, 1: mixed}> */
    private array $former = [];

    /** @var list<string> */
    private array $notFormer = [];

    /** @var list<string> */
    private array $keeps = [];

    /**
     * Marks a table's former records: those with the column set, or with the column holding the value given.
     */
    public function former(string $table, string $column, mixed $value = null): static
    {
        $this->former[$table] = $value === null ? $column : [$column, $value];

        return $this;
    }

    /**
     * Columns, as table.column, named like a former state that do not mark a former record.
     */
    public function notFormer(string ...$columns): static
    {
        $this->notFormer = array_values(array_unique([...$this->notFormer, ...$columns]));

        return $this;
    }

    /**
     * Required links, as table.column, that keep the former record a remaining row names instead of leaving the row
     * out with it.
     */
    public function keeps(string ...$links): static
    {
        $this->keeps = array_values(array_unique([...$this->keeps, ...$links]));

        return $this;
    }

    public function skip(string ...$tables): static
    {
        $this->skipped = array_values(array_unique([...$this->skipped, ...$tables]));

        return $this;
    }

    /** @return array<string, string|array{0: string, 1: mixed}> each table's former record marker */
    public function formerMarkers(): array
    {
        return $this->former;
    }

    /** @return list<string> */
    public function notFormerColumns(): array
    {
        return $this->notFormer;
    }

    /** @return list<string> */
    public function keptLinks(): array
    {
        return $this->keeps;
    }

    /** @return list<string> */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /**
     * A section of the README, given the company and the tables written: lines ending in a newline, or '' for none.
     *
     * @param  Closure(Tenant, list<string>): string  $section
     */
    public function readme(Closure $section): static
    {
        $this->readme[] = $section;

        return $this;
    }

    /**
     * The README's sections for this export, in the order they were added.
     *
     * @param  list<string>  $tables
     */
    public function readmeSections(Tenant $tenant, array $tables): string
    {
        return implode('', array_map(fn (Closure $section) => $section($tenant, $tables), $this->readme));
    }
}

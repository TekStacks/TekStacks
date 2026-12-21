<?php

namespace App\Admin;

/**
 * Rows a package adds to a stack in the admin company page's usage (CompanyUsage): a label and the table whose rows
 * for the company it counts, after the stack's own. A package adds them from its service provider's boot():
 *
 *     $this->app->make(UsageRows::class)->add('assets', 'Widgets', 'widgets');
 *
 * @api
 */
final class UsageRows
{
    /** @var array<string, list<array{0: string, 1: string}>> */
    private array $rows = [];

    /** @param  string  $stack  the stack's key, such as `assets` or `people` */
    public function add(string $stack, string $label, string $table): static
    {
        $this->rows[$stack][] = [$label, $table];

        return $this;
    }

    /** @return list<array{0: string, 1: string}> each row's label and table, in the order they were added */
    public function for(string $stack): array
    {
        return $this->rows[$stack] ?? [];
    }
}

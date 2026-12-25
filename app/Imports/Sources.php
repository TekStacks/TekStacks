<?php

namespace App\Imports;

use InvalidArgumentException;

/**
 * Every source that can hand rows to the intake: the core's spreadsheet, then those packages add from their service
 * provider's boot():
 *
 *     $this->app->make(Sources::class)->add(new Source('intune', 'Intune', 'sync'));
 *
 * @api
 */
final class Sources
{
    /** @var array<string, Source> */
    private array $sources;

    public function __construct()
    {
        $this->sources = ['spreadsheet' => new Source('spreadsheet', 'Spreadsheet', 'file')];
    }

    public function add(Source $source): static
    {
        $this->sources[$source->key] = $source;

        return $this;
    }

    /** @throws InvalidArgumentException when no source has the key */
    public function get(string $key): Source
    {
        return $this->sources[$key] ?? throw new InvalidArgumentException("{$key} is not a source.");
    }

    /** @return array<string, Source> */
    public function all(): array
    {
        return $this->sources;
    }
}

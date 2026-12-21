<?php

namespace App\Files;

/**
 * The file disks the storage check (files:check) proves: the core's attachments and exports, then each one a package
 * stores on. A package adds its own from its service provider's boot():
 *
 *     $this->app->make(FileDisks::class)->add('widgets');
 *
 * @api
 */
final class FileDisks
{
    /** @var list<string> */
    private array $disks = ['attachments', 'exports'];

    public function add(string ...$disks): static
    {
        $this->disks = array_values(array_unique([...$this->disks, ...$disks]));

        return $this;
    }

    /** @return list<string> in the order they were added */
    public function all(): array
    {
        return $this->disks;
    }
}

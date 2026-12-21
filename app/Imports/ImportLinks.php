<?php

namespace App\Imports;

/** Nothing but a record this import wrote is ever linked to. */
final class ImportLinks
{
    /** @var array<string, array<string, int>> */
    private array $written = [];

    /** @var array<string, array<string, string>> rows left out, with why */
    private array $leftOut = [];

    public function set(string $table, string $publicId, int $id): void
    {
        $this->written[$table][$publicId] = $id;
    }

    public function id(string $table, ?string $publicId): ?int
    {
        return $publicId === null ? null : ($this->written[$table][$publicId] ?? null);
    }

    public function has(string $table, string $publicId): bool
    {
        return isset($this->written[$table][$publicId]);
    }

    public function leaveOut(string $table, string $publicId, string $reason): void
    {
        $this->leftOut[$table][$publicId] = $reason;
    }

    public function leftOut(string $table, ?string $publicId): ?string
    {
        return $publicId === null ? null : ($this->leftOut[$table][$publicId] ?? null);
    }
}

<?php

namespace App\Vault;

use App\Models\Tenant;
use App\Vault\Contracts\VaultMode;
use InvalidArgumentException;

/**
 * @api
 */
final class VaultModes
{
    /** @var array<string, VaultMode> */
    private array $modes = [];

    public function register(VaultMode $mode): static
    {
        if (isset($this->modes[$mode->key()])) {
            throw new InvalidArgumentException("A vault mode named {$mode->key()} is already registered.");
        }
        $this->modes[$mode->key()] = $mode;

        return $this;
    }

    public function find(?string $key): ?VaultMode
    {
        return $key === null ? null : ($this->modes[$key] ?? null);
    }

    public function for(Tenant $tenant): ?VaultMode
    {
        return $this->find($tenant->vault_mode);
    }

    /** @return list<VaultMode> */
    public function all(): array
    {
        return array_values($this->modes);
    }
}

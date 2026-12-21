<?php

namespace App\Vault;

use Illuminate\Container\Attributes\Bind;

/**
 * @api
 */
#[Bind(ServerVaultWording::class)]
interface VaultWording
{
    public function serverKey(): string;

    public function missingKey(): string;

    /** @return list<string> How the Vault is protected, one point each. */
    public function protection(): array;

    public function turnOff(): string;
}

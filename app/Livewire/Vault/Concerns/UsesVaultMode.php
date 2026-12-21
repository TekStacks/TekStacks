<?php

namespace App\Livewire\Vault\Concerns;

use App\Tenancy\Tenancy;
use App\Vault\Contracts\VaultMode;
use App\Vault\Vault;
use App\Vault\VaultModes;
use App\Vault\VaultPage;

/**
 * A Vault page's side of the company's vault mode (VaultMode): whether it seals in the browser, the view it draws at
 * this place, and the calls its script makes through vaultCall(). The page says where it is in vaultPage().
 */
trait UsesVaultMode
{
    abstract protected function vaultPage(): VaultPage;

    public function sealsInBrowser(): bool
    {
        return $this->vaultModeInUse()?->sealsInBrowser() ?? false;
    }

    public function vaultView(string $place): ?string
    {
        return $this->vaultModeInUse()?->view($place);
    }

    /** @param  list<mixed>  $arguments */
    public function vaultCall(string $name, array $arguments = []): mixed
    {
        $mode = $this->vaultModeInUse();
        abort_if($mode === null, 404);

        return $mode->call($this->vaultPage(), $name, array_values($arguments));
    }

    private function vaultModeInUse(): ?VaultMode
    {
        $tenant = app(Tenancy::class)->tenant();

        return Vault::on($tenant) ? app(VaultModes::class)->for($tenant) : null;
    }
}

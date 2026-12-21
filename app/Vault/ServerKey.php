<?php

namespace App\Vault;

use App\Models\DeviceConfig;
use App\Models\Secret;
use App\Models\Tenant;
use App\Vault\Contracts\VaultMode;
use Illuminate\Validation\ValidationException;

final class ServerKey implements VaultMode
{
    public function key(): string
    {
        return Vault::TEKSTACKS;
    }

    public function label(): string
    {
        return 'Use '.app(VaultWording::class)->serverKey();
    }

    public function description(): string
    {
        return '(default). Your team has access at once, based on their permissions.';
    }

    public function sealsInBrowser(): bool
    {
        return false;
    }

    public function view(string $place): ?string
    {
        return null;
    }

    public function call(VaultPage $page, string $name, array $arguments): mixed
    {
        abort(404);
    }

    public function seal(Tenant $tenant, Secret $secret, ?array $parts, ?string $sealed): ?string
    {
        if ($parts === null) {
            return null;
        }
        // Editing one part keeps the others: a new passphrase does not drop the private key.
        if ($secret->exists) {
            $parts = [...(json_decode($this->crypto()->decrypt($tenant, $secret->ciphertext, $secret->public_id), true) ?: []), ...$parts];
        }

        return $this->crypto()->encrypt($tenant, json_encode(array_filter($parts, fn ($v) => $v !== null && $v !== '')), $secret->public_id);
    }

    public function open(Tenant $tenant, Secret $secret, string $part, string $ciphertext): string
    {
        $parts = json_decode($this->crypto()->decrypt($tenant, $ciphertext, $secret->public_id), true) ?: [];

        return (string) ($parts[$part] ?? '');
    }

    public function filledParts(Tenant $tenant, Secret $secret): array
    {
        return array_keys(array_filter(json_decode($this->crypto()->decrypt($tenant, $secret->ciphertext, $secret->public_id), true) ?: []));
    }

    public function sealConfig(Tenant $tenant, DeviceConfig $config, ?string $text, ?string $sealed): void
    {
        if (blank($text)) {
            throw ValidationException::withMessages(['config' => 'Paste the config or upload its file.']);
        }
        $config->ciphertext = $this->crypto()->encrypt($tenant, $text, $config->public_id);
        $config->bytes = strlen($text);
    }

    public function openConfig(Tenant $tenant, DeviceConfig $config): string
    {
        return $this->crypto()->decrypt($tenant, $config->ciphertext, $config->public_id);
    }

    public function left(Tenant $tenant): void {}

    /** Resolved each time: VAULT_KEY is read from the configuration when used. */
    private function crypto(): VaultCrypto
    {
        return app(VaultCrypto::class);
    }
}

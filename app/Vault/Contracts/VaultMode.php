<?php

namespace App\Vault\Contracts;

use App\Models\DeviceConfig;
use App\Models\Secret;
use App\Models\Tenant;
use App\Vault\VaultPage;

/**
 * A package registers a mode from its service provider's boot(), and Settings > Vault then offers the choice:
 *
 *     $this->app->make(\App\Vault\VaultModes::class)->register(new MyMode);
 *
 * A mode that seals in the browser never gives the server a value: the core's own add and edit forms step aside, its
 * Add and Edit buttons fire the browser events `vault-secret-form` (with `secret` and `fields` when editing) and
 * `vault-config-form`, and the mode draws its own views and answers its script through call(). Its script registers
 * the Alpine store `vaultKey` with `sealed(value)` and `open(value, recordId)`, which the core's Show, Copy and config
 * viewers use on what the server hands back.
 *
 * @api
 */
interface VaultMode
{
    /** Stored in tenants.vault_mode: lowercase, at most 10 characters. Never change it once released. */
    public function key(): string;

    public function label(): string;

    public function description(): string;

    /** Whether the browser seals and opens every value, so the server never holds the key. */
    public function sealsInBrowser(): bool;

    /**
     * The Blade view the mode draws at a place, or null for none. Places: `settings` (turning it on, where the core's
     * Turn on button would be), `index` (the Vault page), `subject` (a record's Secrets) and `configs` (Config
     * backups). Each is included in the core component's view, so `$wire` is that component.
     */
    public function view(string $place): ?string;

    /**
     * A call from the mode's script, made through the page's vaultCall() (or turnOnWith() on Settings, as `turnOn`).
     * Unknown names abort with 404.
     *
     * @param  list<mixed>  $arguments
     */
    public function call(VaultPage $page, string $name, array $arguments): mixed;

    /**
     * What a secret stores after a save: from its secret parts, or what the browser sealed. Null keeps what it holds.
     *
     * @param  array<string, string|null>|null  $parts
     */
    public function seal(Tenant $tenant, Secret $secret, ?array $parts, ?string $sealed): ?string;

    /** One part as handed to the browser: the value, or what the browser opens itself. */
    public function open(Tenant $tenant, Secret $secret, string $part, string $ciphertext): string;

    /** @return list<string> the parts that hold something, without showing them */
    public function filledParts(Tenant $tenant, Secret $secret): array;

    /** Fills a config copy's ciphertext and bytes from its text, or what the browser sealed. */
    public function sealConfig(Tenant $tenant, DeviceConfig $config, ?string $text, ?string $sealed): void;

    /** A config copy as handed to the browser. */
    public function openConfig(Tenant $tenant, DeviceConfig $config): string;

    /** Called inside the write that switches to another mode or turns the Vault off. */
    public function left(Tenant $tenant): void;
}

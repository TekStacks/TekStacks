<?php

namespace App\Vault;

use App\Audit\Audit;
use App\Models\Secret;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Vault\VaultExported;
use App\Support\CsvCell;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Every secret, decrypted and written to a spreadsheet inside a ZIP encrypted with AES-256. The server's key only; a
 * mode that seals in the browser builds its own export there. The ZIP's key is new and random, shown once and never
 * stored. AES-256 ZIPs open in 7-Zip on Windows, Keka or 7z on a Mac.
 */
final class VaultExport
{
    public function __construct(private readonly VaultCrypto $crypto) {}

    /** @return array{path: string, key: string, name: string} */
    public function build(Tenant $tenant, User $by): array
    {
        if ($tenant->vault_mode !== Vault::TEKSTACKS) {
            throw new RuntimeException('Only a vault with the server\'s key is exported on the server.');
        }

        $rows = [['Label', 'Kind', 'Client', 'Username', 'Secret', 'Passphrase', 'Public key or certificate', 'Expires', 'Notes', 'On']];
        Secret::withoutGlobalScope(OrganizationScope::class)->with(['links.linkable', 'organization'])->orderBy('label')->each(function (Secret $secret) use ($tenant, &$rows) {
            $parts = json_decode($this->crypto->decrypt($tenant, $secret->ciphertext, $secret->public_id), true) ?: [];
            $rows[] = [$secret->label, $secret->kindLabel(), $secret->organization?->name, $secret->username, $parts['value'] ?? '', $parts['passphrase'] ?? '',
                $secret->public_part, $secret->expires_on?->toDateString(), $secret->note,
                $secret->links->map(fn ($l) => $l->linkable ? Holders::kind($l->linkable).': '.Holders::name($l->linkable) : null)->filter()->join('; ')];
        });

        $csv = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($csv, array_map(fn ($v) => CsvCell::safe((string) $v), $row), ',', '"', '');
        }
        rewind($csv);

        $key = Str::password(24, symbols: false);
        $path = tempnam(sys_get_temp_dir(), 'vault');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('vault.csv', stream_get_contents($csv));
        $zip->setEncryptionName('vault.csv', ZipArchive::EM_AES_256, $key);
        $zip->close();

        Audit::record('vault', 'vault_exported', $tenant, ['secrets' => count($rows) - 1]);
        Notification::send($tenant->admins()->get(), new VaultExported($tenant, $by));

        return ['path' => $path, 'key' => $key, 'name' => 'vault-'.$tenant->slug.'-'.now()->local()->format('Y-m-d').'.zip'];
    }
}

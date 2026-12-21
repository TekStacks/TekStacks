<?php

namespace App\Vault;

use App\Mail\MailSwitch;

final class ServerVaultWording implements VaultWording
{
    public function serverKey(): string
    {
        return 'this server\'s key';
    }

    public function missingKey(): string
    {
        return 'This server has no Vault key yet. Run php artisan vault:key on the server to make one.';
    }

    public function protection(): array
    {
        return [
            'Each secret is encrypted with AES-256 under your company\'s own key, which is stored only locked by this server\'s Vault key (VAULT_KEY). Keep VAULT_KEY apart from the database and its backups, so a copy of the database alone opens nothing.',
            'Only roles with See secrets can show one, after a recent password or passkey check, and every time one is shown or copied is recorded with who and when. '
                .(MailSwitch::off() ? 'Admins are told in their Inbox when someone shows an unusual number.' : 'Admins are emailed when someone shows an unusual number.'),
            'Secrets never appear in lists, search, the data export, emails or logs.',
            'This server decrypts your secrets in order to show them to your team, so it is not zero knowledge encryption: whoever runs the server and holds VAULT_KEY can read them.',
        ];
    }

    public function turnOff(): string
    {
        return 'Every secret and its earlier values and every config copy are deleted. This cannot be undone: export first if you need them.';
    }
}

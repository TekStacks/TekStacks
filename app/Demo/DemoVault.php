<?php

namespace App\Demo;

use App\Models\Asset;
use App\Models\Organization;
use App\Models\Secret;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use App\Vault\VaultCrypto;
use Illuminate\Support\Collection;

/**
 * The demo credit union's Vault, with the server's key: device passwords shared across branches, server keys, a
 * certificate and a deploy token, config copies of the core firewall and switch, and a few secrets already shown, so
 * the Vault page and the marketing screenshot have something real to show. Values are made up and never meant to work
 * anywhere.
 */
final class DemoVault
{
    /** @param  list<User>  $team  the people who show secrets, first is the Admin */
    public static function seed(Tenant $tenant, array $team): void
    {
        // Without VAULT_KEY on this server the demo still builds, just without a vault.
        if (! app(VaultCrypto::class)->available()) {
            return;
        }
        $vault = app(Vault::class);
        $admin = $team[0];
        $vault->turnOn(null, $tenant, $admin, Vault::TEKSTACKS);
        $tenant->refresh();

        $byTag = fn (array $tags): Collection => Asset::whereIn('asset_tag', $tags)->get();
        $ofType = fn (string $key, int $limit = 50): Collection => Asset::whereHas('type', fn ($q) => $q->where('key', $key))->orderBy('asset_tag')->limit($limit)->get();

        $add = function (string $kind, string $label, array $parts, iterable $records, array $more = []) use ($vault, $tenant, $admin): Secret {
            $secret = $vault->save(null, $tenant, new Secret, ['kind' => $kind, 'label' => $label, ...$more], $parts, $admin);
            foreach ($records as $record) {
                $vault->link(null, $secret, $record);
            }

            return $secret;
        };

        $branchFirewalls = $add('password', 'FortiGate admin, branches', ['value' => 'demo-Fg8!branch-Q2'], $byTag(['FSCU-10058', 'FSCU-10079', 'FSCU-10100', 'FSCU-10121']),
            ['username' => 'admin', 'note' => 'Same on every branch firewall; changed each quarter.']);
        $add('password', 'FortiGate admin, operations center', ['value' => 'demo-Fg8!ops-Z7'], $byTag(['FSCU-10127', 'FSCU-10151']), ['username' => 'admin']);
        $switches = $add('password', 'UniFi switch SSH', ['value' => 'demo-UniFi-ssh-41'], $ofType('switch'), ['username' => 'fscu-netadmin']);
        $add('password', 'iDRAC root', ['value' => 'demo-idrac-R650'], $ofType('server'), ['username' => 'root']);
        $add('key_pair', 'Backup server SSH key', ['value' => "-----BEGIN OPENSSH PRIVATE KEY-----\ndemo only, not a real key\n-----END OPENSSH PRIVATE KEY-----"],
            $byTag(['FSCU-10158']), ['public_part' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIDemoOnlyNotARealKey backup@fscu']);
        $add('password', 'BIOS password, 2025 laptop refresh', ['value' => 'demo-bios-2025'], $ofType('laptop', 24), ['note' => 'Set by the imaging task sequence.']);
        $add('certificate', 'Online banking EV certificate', ['value' => "-----BEGIN PRIVATE KEY-----\ndemo only\n-----END PRIVATE KEY-----"],
            Service::where('name', 'Online banking EV certificate')->get(), ['public_part' => "-----BEGIN CERTIFICATE-----\ndemo only\n-----END CERTIFICATE-----", 'expires_on' => now()->addDays(58)->toDateString()]);
        $add('token', 'Website deploy token', ['value' => 'demo-deploy-token-fscu'], Service::where('name', 'fscu.example')->get(),
            ['expires_on' => now()->addDays(96)->toDateString()]);

        // Config copies of the operations center's core firewall and switch.
        foreach ([['FSCU-10127', ['Before the guest Wi-Fi VLAN', 'After the guest Wi-Fi VLAN', 'Quarterly backup']], ['FSCU-10128', ['Before the camera VLAN', 'After the camera VLAN']]] as [$tag, $notes]) {
            $asset = Asset::where('asset_tag', $tag)->first();
            foreach ($notes as $n => $note) {
                $vault->saveConfig(null, $tenant, $asset, "config system global\n    set hostname \"{$tag}\"\nend\n# demo configuration copy {$n}\n", null, $note, null, null, $admin);
            }
        }

        // A few shown already, so the Vault page has a history.
        foreach ([[$team[1] ?? $admin, $branchFirewalls], [$team[2] ?? $admin, $switches], [$admin, $switches]] as [$user, $secret]) {
            auth()->guard('web')->setUser($user);
            $vault->reveal($tenant, $secret, 'value', $user);
        }
        auth()->guard('web')->setUser($admin);
    }

    /**
     * The demo MSP's Vault: on with the server's key, with secrets on its own equipment and on a client's, so an MSP
     * sees secrets kept apart per client. Runs inside the MSP's tenancy, after its clients are built.
     */
    public static function seedMsp(Tenant $tenant, User $admin, Organization $own, Organization $client): void
    {
        if (! app(VaultCrypto::class)->available()) {
            return;
        }
        $vault = app(Vault::class);
        $tenancy = app(Tenancy::class);
        $vault->turnOn(null, $tenant, $admin, Vault::TEKSTACKS);
        $tenant->refresh();

        $add = function (string $kind, string $label, array $parts, iterable $records, array $more = []) use ($vault, $tenant, $admin): void {
            $secret = $vault->save(null, $tenant, new Secret, ['kind' => $kind, 'label' => $label, ...$more], $parts, $admin);
            foreach ($records as $record) {
                $vault->link(null, $secret, $record);
            }
        };
        $ofType = fn (string $key): Collection => Asset::whereHas('type', fn ($q) => $q->where('key', $key))->orderBy('asset_tag')->get();

        $tenancy->useOrganization($own);
        $add('password', 'FortiGate admin', ['value' => 'demo-summit-fw'], $ofType('firewall'), ['username' => 'admin']);
        $add('password', 'NAS admin', ['value' => 'demo-summit-nas'], $ofType('storage'), ['username' => 'admin']);

        $tenancy->useOrganization($client);
        $add('password', 'FortiGate admin', ['value' => 'demo-client-fw'], $ofType('firewall'), ['username' => 'admin', 'note' => 'Both offices.']);
        $add('password', 'UniFi device SSH', ['value' => 'demo-client-unifi'], $ofType('access_point')->concat($ofType('switch')), ['username' => 'summit-ssh']);
        $add('password', 'iDRAC root', ['value' => 'demo-client-idrac'], $ofType('server'), ['username' => 'root']);
        foreach ($ofType('firewall')->take(1) as $firewall) {
            $vault->saveConfig(null, $tenant, $firewall, "config system global\n    set hostname \"{$firewall->asset_tag}\"\nend\n", null, 'Before the guest Wi-Fi change', null, null, $admin);
        }
        $tenancy->useOrganization($own);
    }
}

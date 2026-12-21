<?php

namespace App\Catalog;

use App\Models\DeviceModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Reads NetBox's community device type library (github.com/netbox-community/devicetype-library, CC0-1.0) from a local
 * checkout into the catalog as community entries. Each device's individual ports become our port runs. A rerun updates
 * an entry only while nobody has changed it since the import; a changed entry is left alone (corrections arrive as
 * suggestions instead).
 */
class LibraryImport
{
    /** NetBox interface types we model, as [our kind, speed]. Virtual, wireless and stacking ports are left out. */
    private const INTERFACES = [
        '100base-tx' => ['rj45', '100M'], '1000base-t' => ['rj45', '1G'], '2.5gbase-t' => ['rj45', '2.5G'],
        '5gbase-t' => ['rj45', '5G'], '10gbase-t' => ['rj45', '10G'],
        '1000base-x-sfp' => ['sfp', '1G'], '10gbase-x-sfpp' => ['sfp_plus', '10G'], '25gbase-x-sfp28' => ['sfp28', '25G'],
        '40gbase-x-qsfpp' => ['qsfp', '40G'], '100gbase-x-qsfp28' => ['qsfp', '100G'],
    ];

    private const POE = [
        'type1-ieee802.3af' => 'poe', 'type2-ieee802.3at' => 'poe_plus', 'type3-ieee802.3bt' => 'poe_bt', 'type4-ieee802.3bt' => 'poe_bt',
        'passive-24v-2pair' => 'passive', 'passive-24v-4pair' => 'passive', 'passive-48v-2pair' => 'passive', 'passive-48v-4pair' => 'passive',
    ];

    /** Makers whose library devices are cameras (kept in step with migration 000067). */
    public const CAMERA_MAKERS = ['360 Vision Technology', 'Dahua', 'Hikvision', 'HiLook', 'Uniview', 'Vivotek', 'i-PRO', 'LILIN', 'TVT Digital',
        'Kedacom', 'Arecont Vision', 'Axis', 'Hanwha', 'Hanwha Vision', 'Hanwha Techwin', 'Avigilon', 'Mobotix', 'Milesight', 'Reolink', 'Amcrest', 'Lorex',
        'AVYCON', 'NOVUS', 'Hyundai', 'Grundig', 'Illustra', 'Interlogix', 'AVTech', 'HikMicro', 'GeoVision', 'Secureye', 'Zavio', 'CNB', 'GW Security',
        'Bolin Technology', 'Yudor', 'IndigoVision', 'Redvision', 'Vicon', 'Pelco', 'Sunell', 'Honeywell Security', 'Provision-ISR', 'Ganz', 'Speco'];

    /** Makers whose wireless devices are access points (a radio alone also marks meters, plugs and mini PCs). */
    private const AP_MAKERS = ['Ubiquiti', 'Aruba', 'HPE Aruba', 'HPE', 'Cisco', 'Cisco Meraki', 'Ruckus', 'Ruckus Wireless', 'CommScope', 'Cambium Networks',
        'EnGenius', 'Juniper', 'Mist', 'Extreme Networks', 'TP-Link', 'Netgear', 'LANCOM', 'Zyxel', 'MikroTik', 'Grandstream', 'AVM', 'Fortinet', 'Aerohive', 'Edimax', 'D-Link'];

    /** A powered device's PoE class, as the camera power choice. */
    private const POWERED_BY = ['type1-ieee802.3af' => 'poe', 'type2-ieee802.3at' => 'poe_plus', 'type3-ieee802.3bt' => 'poe_bt', 'type4-ieee802.3bt' => 'poe_bt'];

    /** Model names that mark a server. */
    private const SERVERS = '/poweredge|proliant|thinksystem|ucs[ -]?c|primergy|supermicro sys|\\bsys-\\d/i';

    /** Makers whose network devices are firewalls. */
    private const FIREWALL_MAKERS = ['Fortinet', 'Palo Alto Networks', 'SonicWall', 'WatchGuard', 'Netgate', 'Sophos', 'Check Point', 'Barracuda', 'Forcepoint', 'Stormshield', 'Deciso'];

    /** Makers whose devices are storage. */
    private const STORAGE_MAKERS = ['Synology', 'QNAP', 'NetApp', 'Pure Storage', 'Nimble Storage', 'TrueNAS', 'iXsystems'];

    private const PATTERNS = [
        'camera' => '/\\bipc|camera|\\bdome\\b|bullet|\\bptz\\b|turret|\\bmv\\d{2}|\\buvc|\\bg[3-6]-|\\bvigi|\\bnd[eipsv]-|\\bnbe-|\\bnbn-|\\bnt[ie]-|flexidome|autodome|dinion|\\bmic ?ip/i',
        'firewall' => '/\\bfpr ?\\d|firepower|ngfw|\\basa ?55|\\bsrx ?\\d|fortigate|\\bpa-\\d|opnsense/i',
        'not_firewall' => '/fortiswitch|fortiap|\\bfs-\\d|\\bfap-|switch|\\bap\\b/i',
        'ups' => '/(?<![a-z])ups|riello|\\bonline\\b|smart-?ups|\\bsm[tx]\\d|\\bsrt\\d|\\b9px|\\b9sx|\\b5p[x]?\\d|\\bpr\\d{3,4}|\\bol\\d{3,5}|back-?ups/i',
        'storage' => '/powervault|\\bmsa ?\\d|unity ?\\d|flasharray|\\bnas\\b|\\bds\\d{3,4}|\\brs\\d{3,4}|\\bts-\\d{3,4}|equallogic|compellent|storwize|flashsystem/i',
        'router' => '/router|\\bisr ?\\d|\\basr ?\\d|edgerouter|\\ber-\\d|\\bccr\\d|\\brb\\d|\\bmx\\d{2,3}\\b|\\bc8\\d{3}|catalyst 8\\d{3}/i',
        'access_point' => '/access ?point|\\buap\\b|\\buap-|\\bu[67]-|\\beap\\d|\\bfap-|\\bap-?\\d|\\biap-|\\bmr\\d{2}|\\bair-|\\bc91\\d\\d|\\bcw91\\d\\d|\\bwax\\d|\\bwac\\d/i',
        'patch_panel' => '/patch ?panel|\\bpanel\\b|housing|cassette|keystone|fiber enclosure|fibre panel/i',
    ];

    /**
     * Our type for a library device. The library has no types, so this reads what the device carries (power outlets,
     * console server ports, front and rear ports, radios, Ethernet ports) and its maker and model name. Anything it
     * cannot tell is left untyped for a site admin.
     *
     * @param  list<array{count: int}>  $runs
     */
    public function typeOf(array $yaml, string $model, array $runs): ?string
    {
        $make = (string) ($yaml['manufacturer'] ?? '');
        $named = $model.' '.($yaml['part_number'] ?? '');   // not the comments: their datasheet links name other things
        $interfaces = collect($yaml['interfaces'] ?? [])->filter(fn ($i) => is_array($i));
        $radios = $interfaces->filter(fn ($i) => str_starts_with((string) ($i['type'] ?? ''), 'ieee802.11'))->count();
        $wired = array_sum(array_column($runs, 'count'));
        $outlets = count($yaml['power-outlets'] ?? []);

        return match (true) {
            $this->makerIn($make, self::CAMERA_MAKERS) || (bool) preg_match(self::PATTERNS['camera'], $named) => 'camera',
            count($yaml['console-server-ports'] ?? []) >= 4 => 'console_server',
            $outlets >= 4 && ((bool) preg_match(self::PATTERNS['ups'], $named) || $this->makerIn($make, ['Riello'])) => 'ups',
            $outlets >= 4 => 'pdu',
            count($yaml['front-ports'] ?? []) >= 4 || ($wired === 0 && (bool) preg_match(self::PATTERNS['patch_panel'], $named)) => 'patch_panel',
            (bool) preg_match(self::PATTERNS['firewall'], $named)
                || ($this->makerIn($make, self::FIREWALL_MAKERS) && $wired > 0 && ! preg_match(self::PATTERNS['not_firewall'], $named)) => 'firewall',
            $this->makerIn($make, self::STORAGE_MAKERS) || (bool) preg_match(self::PATTERNS['storage'], $named) => 'storage',
            (bool) preg_match(self::SERVERS, $named) => 'server',
            (bool) preg_match(self::PATTERNS['router'], $named) => 'router',
            ($radios > 0 && $wired <= 2 && $this->makerIn($make, self::AP_MAKERS)) || (bool) preg_match(self::PATTERNS['access_point'], $named) => 'access_point',
            $wired >= 5 => 'switch',
            default => null,
        };
    }

    /** @return array{created: int, updated: int, unchanged: int, kept: int, failed: list<string>} */
    public function run(string $path, bool $dryRun = false): array
    {
        $done = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'kept' => 0, 'failed' => []];
        // An entry a later update brings is new to the library; the first import's twelve thousand are not.
        $listedAt = DeviceModel::where('source', 'library')->exists() ? now() : null;
        $root = rtrim($path, '/').'/device-types';
        if (! is_dir($root)) {
            throw new \InvalidArgumentException("No device-types folder in {$path}. Clone the library there first.");
        }

        foreach (glob($root.'/*/*.{yaml,yml}', GLOB_BRACE) ?: [] as $file) {
            $relative = Str::after($file, rtrim($path, '/').'/');
            // A link could point anywhere on the server; only real files in the clone are read.
            if (is_link($file) || is_link(dirname($file))) {
                $done['failed'][] = $relative.': a symbolic link, skipped';

                continue;
            }
            try {
                $raw = (string) file_get_contents($file);
                $attributes = $this->attributes(Yaml::parse($raw), $relative, hash('sha256', $raw));
            } catch (Throwable $e) {
                $done['failed'][] = $relative.': '.Str::limit($e->getMessage(), 120);

                continue;
            }
            if ($attributes === null) {
                continue;
            }

            $existing = DeviceModel::where('slug', $attributes['slug'])->first();
            $outcome = match (true) {
                $existing === null => 'created',
                $existing->source !== 'library' || $existing->version > 1 => 'kept',
                // Unchanged only when the file and what this import makes of it are both the same, so a better import
                // reaches untouched entries.
                $existing->source_sha === $attributes['source_sha'] && $this->same($existing, $attributes) => 'unchanged',
                default => 'updated',
            };
            $done[$outcome]++;
            if ($dryRun || in_array($outcome, ['unchanged', 'kept'], true)) {
                continue;
            }

            DB::transaction(function () use ($existing, $attributes, $listedAt) {
                $model = $existing ?? (new DeviceModel)->forceFill(['listed_at' => $listedAt]);
                $model->forceFill([...$attributes, 'version' => $existing?->version ?? 1])->save();
                DB::table('device_model_versions')->updateOrInsert(['device_model_id' => $model->id, 'version' => $model->version],
                    ['data' => json_encode($attributes), 'reason' => 'Imported from the device library', 'created_at' => now()]);
            });
        }

        return $done;
    }

    private function same(DeviceModel $existing, array $attributes): bool
    {
        foreach (['type_key', 'u_height', 'full_depth', 'specs', 'port_runs', 'aliases', 'max_draw_w', 'typical_draw_w'] as $field) {
            if ($existing->{$field} != $attributes[$field]) {
                return false;
            }
        }

        return true;
    }

    /**
     * The library's rack face images (elevation-images/<maker>/<slug>.front.png and .rear), matched to entries by slug,
     * re-encoded and stored on the platform's storage by RackImages. An image already stored unchanged is skipped; a
     * changed one replaces the library's earlier one. Files named any other way are counted as unmatched.
     *
     * @return array{stored: int, unchanged: int, unmatched: int, refused: list<string>}
     */
    public function images(string $path, bool $dryRun = false): array
    {
        $done = ['stored' => 0, 'unchanged' => 0, 'unmatched' => 0, 'refused' => []];
        $root = rtrim($path, '/').'/elevation-images';
        if (! is_dir($root)) {
            return $done;
        }
        $images = app(RackImages::class);

        foreach (glob($root.'/*/*.{png,jpg,jpeg,webp,PNG,JPG,JPEG,WEBP}', GLOB_BRACE) ?: [] as $file) {
            if (is_link($file) || is_link(dirname($file))) {
                continue;
            }
            // Most files are <slug>.front.png or .rear.png; a few say .back, or spell the slug in capitals.
            if (! preg_match('/^(.+)\.(front|rear|back)\.[a-z]+$/i', basename($file), $m) || ! ($entry = DeviceModel::where('slug', strtolower($m[1]))->first())) {
                $done['unmatched']++;

                continue;
            }
            $face = strtolower($m[2]) === 'front' ? 'front' : 'rear';
            $bytes = (string) file_get_contents($file);
            $sha = hash('sha256', $bytes);
            $existing = $entry->images()->where('source', 'library')->where('face', $face)->first();
            // A site admin removed the library's image for this face: later updates leave it out too.
            if ($existing?->source_sha === $sha || $existing?->removed_at !== null) {
                $done['unchanged']++;

                continue;
            }
            if ($dryRun) {
                $done['stored']++;

                continue;
            }
            try {
                $images->store($entry, $face, $bytes, 'library', null, $sha);
                if ($existing) {
                    Storage::disk(RackImages::DISK)->delete($existing->path);
                    $existing->delete();
                }
                $done['stored']++;
            } catch (ValidationException $e) {
                $done['refused'][] = basename($file).': '.collect($e->errors())->flatten()->first();
            }
        }

        return $done;
    }

    /** @param  list<string>  $makers  compared as ModelMatch::key does: case, spaces and punctuation ignored */
    private function makerIn(string $make, array $makers): bool
    {
        return in_array(ModelMatch::key($make), array_map(fn ($m) => ModelMatch::key($m), $makers), true);
    }

    /**
     * One library file as catalog columns, or null when it is not a device we can use. @return array<string,
     * mixed>|null
     */
    public function attributes(mixed $yaml, string $path, string $sha): ?array
    {
        if (! is_array($yaml) || blank($yaml['manufacturer'] ?? null) || blank($yaml['model'] ?? null) || blank($yaml['slug'] ?? null)) {
            return null;
        }
        $runs = $this->portRuns($yaml['interfaces'] ?? []);
        $model = (string) $yaml['model'];
        $type = $this->typeOf($yaml, $model, $runs);
        $height = $type !== 'camera' && (float) ($yaml['u_height'] ?? 0) > 0 ? (float) $yaml['u_height'] : null;
        // A device powered over its network port says so; for a camera that is how it is powered.
        $powered = collect($yaml['interfaces'] ?? [])->first(fn ($i) => is_array($i) && ($i['poe_mode'] ?? null) === 'pd');
        $specs = $type === 'camera' && $powered ? ['power' => self::POWERED_BY[$powered['poe_type'] ?? ''] ?? 'poe'] : [];
        // The library repeats the whole device's draw on each power supply (two PSUs both say 240 W), so the device
        // draws the largest one, not their sum.
        $supplies = collect($yaml['power-ports'] ?? [])->filter(fn ($p) => is_array($p));
        $draw = (int) $supplies->max(fn ($p) => (int) ($p['maximum_draw'] ?? 0));
        $typical = (int) $supplies->max(fn ($p) => (int) ($p['allocated_draw'] ?? 0));

        return [
            'make' => Str::limit((string) $yaml['manufacturer'], 120, ''),
            'model' => Str::limit($model, 160, ''),
            'slug' => Str::limit((string) $yaml['slug'], 200, ''),
            'match_key' => ModelMatch::key($model),
            'aliases' => array_values(array_unique(array_filter([
                filled($yaml['part_number'] ?? null) ? ModelMatch::key((string) $yaml['part_number']) : null,
                preg_match('/^[A-Za-z]{2,3}-(.+)$/', $model, $m) ? ModelMatch::key($m[1]) : null,   // TL-SG3428X is sold as SG3428X
            ], fn ($a) => $a && $a !== ModelMatch::key($model)))),
            'part_number' => filled($yaml['part_number'] ?? null) ? Str::limit((string) $yaml['part_number'], 120, '') : null,
            'type_key' => $type,
            // NetBox requires both; for a device that never goes in a rack they are placeholders, so they are dropped.
            'u_height' => $height,
            'full_depth' => $height && isset($yaml['is_full_depth']) ? (bool) $yaml['is_full_depth'] : null,
            'specs' => $specs ?: null,
            'airflow' => $yaml['airflow'] ?? null,
            'weight_kg' => $this->kilograms($yaml),
            'port_runs' => $runs ?: null,
            'max_draw_w' => $draw ?: null,
            'typical_draw_w' => $typical ?: null,
            'datasheet_url' => preg_match('/\((https?:\/\/[^)\s]+)\)/', (string) ($yaml['comments'] ?? ''), $u) ? Str::limit($u[1], 500, '') : null,
            'source' => 'library',
            'source_path' => Str::limit($path, 300, ''),
            'source_sha' => $sha,
        ];
    }

    /**
     * Consecutive ports of the same kind, speed and PoE become one run, in the device's own order. @return
     * list<array{count: int, kind: string, speed: string, poe: ?string}>
     */
    public function portRuns(array $interfaces): array
    {
        $runs = [];
        foreach ($interfaces as $interface) {
            if (! is_array($interface) || ($interface['mgmt_only'] ?? false) || ! isset(self::INTERFACES[$interface['type'] ?? ''])) {
                continue;
            }
            [$kind, $speed] = self::INTERFACES[$interface['type']];
            $poe = ($interface['poe_mode'] ?? null) === 'pse' ? (self::POE[$interface['poe_type'] ?? ''] ?? 'poe') : null;
            $last = array_key_last($runs);
            if ($last !== null && [$runs[$last]['kind'], $runs[$last]['speed'], $runs[$last]['poe']] === [$kind, $speed, $poe]) {
                $runs[$last]['count']++;
            } else {
                $runs[] = ['count' => 1, 'kind' => $kind, 'speed' => $speed, 'poe' => $poe];
            }
        }

        return $runs;
    }

    private function kilograms(array $yaml): ?float
    {
        if (! isset($yaml['weight']) || ! is_numeric($yaml['weight'])) {
            return null;
        }

        return round((float) $yaml['weight'] * match ($yaml['weight_unit'] ?? 'kg') {
            'g' => 0.001, 'lb' => 0.453592, 'oz' => 0.0283495, default => 1
        }, 2);
    }
}

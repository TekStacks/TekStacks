<?php

namespace App\Assets;

/**
 * The fields each built in type carries in `assets.specs`. Keys not listed
 * for a type are rejected, so a typo cannot quietly create a new field.
 * Tenant made types have none; custom fields cover them.
 */
final class TypeSpecs
{
    // A computer's hostname is the asset's own "Name or hostname" field.
    private const COMPUTER = [
        'os' => 'Operating system',
        'cpu' => 'CPU',
        'ram' => 'RAM',
        'storage' => 'Storage',
        'mac_address' => 'MAC address',
    ];

    /** A camera's details: its shape, how it is powered, its lenses and what it can do. */
    private const CAMERA = [
        'form_factor' => 'Form factor',
        'power' => 'Power',
        'lens_count' => 'Lenses',
        'resolution_mp' => 'Resolution (MP)',
        'ptz' => 'Pan, tilt, zoom',
        'heater' => 'Heater',
        'ir_range_m' => 'Infrared range (m)',
        'microphone' => 'Microphone',
        'ip_rating' => 'Weather rating',
        'ip_address' => 'IP address',
        'mac_address' => 'MAC address',
        'management_url' => 'Management URL',
    ];

    /** Fields picked from a list, by key. @var array<string, array<string, string>> */
    public const CHOICES = [
        'form_factor' => ['dome' => 'Dome', 'bullet' => 'Bullet', 'turret' => 'Turret', 'box' => 'Box', 'ptz' => 'PTZ', 'fisheye' => 'Fisheye',
            'cube' => 'Cube', 'multi_sensor' => 'Multi-sensor', 'doorbell' => 'Doorbell', 'other' => 'Other'],
        'power' => ['poe' => 'PoE (802.3af)', 'poe_plus' => 'PoE+ (802.3at)', 'poe_bt' => 'PoE++ (802.3bt)', 'dc12' => '12 V DC', 'dc_or_poe' => '12 V DC or PoE',
            'ac24' => '24 V AC', 'other' => 'Other'],
        'ip_rating' => ['indoor' => 'Indoor', 'ip66' => 'IP66', 'ip67' => 'IP67', 'ip68' => 'IP68'],
        // A server or storage with one set is a host for virtual machines.
        'hypervisor' => ['esxi' => 'VMware ESXi', 'hyperv' => 'Microsoft Hyper-V', 'proxmox' => 'Proxmox VE', 'xcpng' => 'XCP-ng', 'ahv' => 'Nutanix AHV', 'other' => 'Other'],
    ];

    /** Types that can be a hypervisor host: servers, and storage for hyperconverged boxes. */
    public const HOST_TYPES = ['server', 'storage'];

    /** Details that belong to the model, not to one unit, so the device catalog can carry and fill them. */
    public const MODEL_LEVEL = ['form_factor', 'power', 'lens_count', 'resolution_mp', 'ptz', 'heater', 'ir_range_m', 'microphone', 'ip_rating'];

    public const BOOLEANS = ['ptz', 'heater', 'microphone'];

    /** Number fields, with their range. @var array<string, array{0: int|float, 1: int|float}> */
    public const NUMBERS = ['lens_count' => [1, 16], 'resolution_mp' => [0.3, 100], 'ir_range_m' => [0, 500], 'cpu_cores' => [1, 4096]];

    /** A stored value as people read it: Yes or No, a choice's name, or the value itself. */
    public static function display(string $key, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match (true) {
            in_array($key, self::BOOLEANS, true) => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No',
            isset(self::CHOICES[$key]) => self::CHOICES[$key][$value] ?? (string) $value,
            default => (string) $value,
        };
    }

    /** Fields holding a web address, shown as a link that opens in a new tab. */
    public const URLS = ['management_url'];

    /** @return array<string, string> key => label */
    public static function for(?string $typeKey): array
    {
        return match ($typeKey) {
            'laptop', 'desktop', 'workstation' => self::COMPUTER,
            'server' => [...self::COMPUTER, 'cpu_cores' => 'CPU cores', 'hypervisor' => 'Hypervisor', 'rack_location' => 'Rack location', 'ip_address' => 'IP address', 'management_url' => 'Management URL (iDRAC, iLO, IPMI)'],
            'storage' => ['ip_address' => 'IP address', 'mac_address' => 'MAC address', 'management_url' => 'Management URL', 'hypervisor' => 'Hypervisor', 'cpu_cores' => 'CPU cores', 'ram' => 'RAM'],
            'phone', 'tablet' => ['imei' => 'IMEI', 'phone_number' => 'Phone number', 'carrier' => 'Carrier', 'os' => 'Operating system'],
            'monitor' => ['size' => 'Size', 'resolution' => 'Resolution'],
            'printer' => ['ip_address' => 'IP address', 'mac_address' => 'MAC address', 'management_url' => 'Management URL'],
            'network', 'switch', 'router', 'firewall', 'access_point', 'console_server', 'ups', 'pdu' => ['ip_address' => 'IP address', 'mac_address' => 'MAC address', 'management_url' => 'Management URL'],
            'dock' => ['connection' => 'Connection type'],
            'camera' => self::CAMERA,
            default => [],
        };
    }
}

<?php

namespace App\Assets;

/**
 * The identifiers each maker prints on its equipment, beyond the serial.
 * Stored in `assets.identifiers`, accepted only for the make they belong to.
 * Dell's service tag is its serial, and its express service code is worked
 * out from it.
 */
final class MakeIdentifiers
{
    /** @return array<string, string> key => label */
    public static function fields(?string $makeKey): array
    {
        return match ($makeKey) {
            'lenovo' => ['machine_type' => 'Machine type (MT)', 'model_number' => 'Model number (MTM)'],
            'hp' => ['product_number' => 'Product number'],
            default => [],
        };
    }

    /** What the maker calls its serial number. */
    public static function serialLabel(?string $makeKey): string
    {
        return match ($makeKey) {
            'dell' => 'Service tag',
            default => 'Serial number',
        };
    }

    /**
     * Identifiers worked out from the serial rather than typed.
     *
     * @return array<string, string> label => value
     */
    public static function derived(?string $makeKey, ?string $serial): array
    {
        return match ($makeKey) {
            'dell' => array_filter(['Express service code' => ExpressServiceCode::formatted($serial)]),
            default => [],
        };
    }
}

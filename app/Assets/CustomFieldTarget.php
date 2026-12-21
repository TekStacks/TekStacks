<?php

namespace App\Assets;

use App\Features\FeatureKey;

/**
 * A record kind a custom field can apply to: its key (stored as the field's applies_to), its label on the custom
 * fields page, the feature a company needs to add a field for it (none for the core's), and whether the v1 API lists
 * and accepts its fields.
 *
 * @api
 */
final readonly class CustomFieldTarget
{
    public function __construct(
        public string $key,
        public string $label,
        public ?FeatureKey $feature = null,
        public bool $api = true,
    ) {}
}

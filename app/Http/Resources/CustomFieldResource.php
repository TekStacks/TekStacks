<?php

namespace App\Http\Resources;

use App\Models\AssetField;
use Illuminate\Http\Request;

/**
 * A custom field equipment, vendors, locations or virtual machines carry in `custom` (`applies_to`), for /v1/custom-fields. `type` is the
 * equipment type an equipment field applies to, or null for every type.
 *
 * @property AssetField $resource
 */
class CustomFieldResource extends PublicResource
{
    public const OBJECT = 'custom_field';

    public const WITH = ['type'];

    protected function fields(Request $request): array
    {
        $field = $this->resource;

        return [
            'key' => $field->key,
            'applies_to' => $field->applies_to,
            'label' => $field->label,
            'help' => $field->help,
            'kind' => $this->enum($field->kind),
            'options' => $field->options ?? [],
            'type' => $this->stub('type'),
            'required' => (bool) $field->required,
            'sort' => (int) $field->sort,
            'archived_at' => $this->time($field->archived_at),
        ];
    }
}

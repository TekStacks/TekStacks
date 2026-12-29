<?php

namespace App\Http\Resources;

use App\Models\AssetField;
use Illuminate\Http\Request;

/**
 * A custom field equipment, vendors, locations or virtual machines carry in `custom` (`applies_to`), for /v1/custom-fields. `types` are the
 * equipment types an equipment field applies to, none meaning every type.
 *
 * @property AssetField $resource
 */
class CustomFieldResource extends PublicResource
{
    public const OBJECT = 'custom_field';

    public const WITH = ['types'];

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
            'types' => $this->stubs('types'),
            'required' => (bool) $field->required,
            'sort' => (int) $field->sort,
            'archived_at' => $this->time($field->archived_at),
        ];
    }
}

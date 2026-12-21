<?php

namespace App\Assets;

use App\Auth\Actor;
use App\Models\AssetField;
use App\Models\AssetType;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The custom fields a company tracks on equipment, vendors, locations, virtual machines or a package's record kind,
 * each a target in CustomFieldTargets. A field's kind and what it applies to are fixed once it is
 * created, so stored values keep their meaning. An equipment field may be for one type. Each needs catalog.manage.
 */
final class CustomFields
{
    /**
     * @param  array<string, mixed>  $data  label, help, kind and applies_to (on an add; equipment by default), options,
     *                                      asset_type_id (an integer key, for an equipment field), required
     */
    public function save(?Actor $actor, ?AssetField $field, array $data): AssetField
    {
        Authorize::to($actor, 'catalog.manage');

        $data = Arr::only($data, $field === null
            ? ['label', 'help', 'kind', 'applies_to', 'options', 'asset_type_id', 'required']
            : ['label', 'help', 'options', 'asset_type_id', 'required']);
        if ($field === null) {
            $data['applies_to'] = filled($data['applies_to'] ?? null) ? $data['applies_to'] : 'equipment';
        }
        $appliesTo = $field?->applies_to ?? $data['applies_to'];
        $kind = $field?->kind ?? FieldKind::tryFrom((string) ($data['kind'] ?? ''));
        $sometimes = $field === null ? [] : ['sometimes'];
        $targets = app(CustomFieldTargets::class);

        Validator::make($data, [
            'label' => [...$sometimes, 'required', 'string', 'max:100'],
            'help' => ['nullable', 'string', 'max:255'],
            'kind' => [...$sometimes, 'required', Rule::enum(FieldKind::class)],
            'options' => [...$sometimes, $kind === FieldKind::Select ? 'required' : 'nullable', 'array'],
            'options.*' => ['string', 'max:255'],
            'applies_to' => [...$sometimes, 'required', Rule::in(array_keys($targets->all())),
                fn (string $attribute, mixed $value, \Closure $fail) => $targets->allows(app(Tenancy::class)->tenant(), (string) $value)
                    || $fail("Fields for {$targets->label((string) $value)} need a feature this company does not have.")],
            'asset_type_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => $appliesTo !== 'equipment'
                ? $fail('Only an equipment field is for one type.')
                : (AssetType::whereKey($value)->exists() || $fail('Pick one of the listed types.'))],
            'required' => ['sometimes', 'boolean'],
        ], [], ['asset_type_id' => 'type', 'applies_to' => 'applies to', 'options' => 'choices'])->validate();

        if ($field !== null) {
            $field->update($data);

            return $field;
        }

        return AssetField::create($data);
    }

    public function archive(?Actor $actor, AssetField $field, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');

        $field->forceFill(['archived_at' => $archived ? now() : null])->save();
    }
}

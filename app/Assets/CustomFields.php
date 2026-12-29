<?php

namespace App\Assets;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\AssetField;
use App\Models\AssetType;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The custom fields a company tracks on equipment, vendors, locations, virtual machines or a package's record kind,
 * each a target in CustomFieldTargets. A field's kind and what it applies to are fixed once it is
 * created, so stored values keep their meaning. An equipment field may be for chosen types, none meaning every type.
 * Each needs catalog.manage.
 */
final class CustomFields
{
    /**
     * @param  array<string, mixed>  $data  label, help, kind and applies_to (on an add; equipment by default), options,
     *                                      asset_type_ids (integer keys, for an equipment field; none for every type;
     *                                      replaces its types), required
     */
    public function save(?Actor $actor, ?AssetField $field, array $data): AssetField
    {
        Authorize::to($actor, 'catalog.manage');

        $data = Arr::only($data, $field === null
            ? ['label', 'help', 'kind', 'applies_to', 'options', 'asset_type_ids', 'required']
            : ['label', 'help', 'options', 'asset_type_ids', 'required']);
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
            'asset_type_ids' => ['nullable', 'array', fn (string $attribute, mixed $value, \Closure $fail) => $appliesTo !== 'equipment' && $value !== []
                && $fail('Only an equipment field is for chosen types.')],
            'asset_type_ids.*' => ['integer', fn (string $attribute, mixed $value, \Closure $fail) => AssetType::whereKey($value)->exists() || $fail('Pick one of the listed types.')],
            'required' => ['sometimes', 'boolean'],
        ], [], ['asset_type_ids' => 'types', 'applies_to' => 'applies to', 'options' => 'choices'])->validate();

        $typeIds = array_key_exists('asset_type_ids', $data) ? array_values(array_unique(array_map('intval', $data['asset_type_ids'] ?? []))) : null;
        unset($data['asset_type_ids']);

        return DB::transaction(function () use ($field, $data, $typeIds) {
            if ($field !== null) {
                $field->update($data);
            } else {
                $field = AssetField::create($data);
            }
            if ($typeIds !== null) {
                self::placeOn($field, $typeIds);
            }

            return $field;
        });
    }

    /**
     * Sets the equipment types a field applies to and logs the change by name. The caller has checked catalog.manage.
     *
     * @param  list<int>  $typeIds  none for every type
     *
     * @internal
     */
    public static function placeOn(AssetField $field, array $typeIds): void
    {
        $from = self::typeNames($field->types()->get());
        if (array_merge(...array_values($field->types()->sync($typeIds))) !== []) {
            $field->touchQuietly();
        }
        $field->unsetRelation('types');
        $to = self::typeNames($field->types()->get());
        if ($from !== $to) {
            Audit::record('asset_field', 'types_changed', $field, ['from' => $from, 'to' => $to]);
        }
    }

    /**
     * A field's types by name in order, or "Every type".
     *
     * @param  iterable<AssetType>  $types
     */
    public static function typeNames(iterable $types): string
    {
        $names = collect($types)->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return $names->isEmpty() ? 'Every type' : $names->join(', ');
    }

    public function archive(?Actor $actor, AssetField $field, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');

        $field->forceFill(['archived_at' => $archived ? now() : null])->save();
    }
}

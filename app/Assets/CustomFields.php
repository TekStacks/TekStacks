<?php

namespace App\Assets;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetType;
use App\Models\Location;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The custom fields a company tracks on equipment, vendors, locations, virtual machines or a package's record kind,
 * each a target in CustomFieldTargets. What a field applies to is fixed once it is created, and its kind once a record
 * has a value for it, so stored values keep their meaning. An equipment field may be for chosen types, none meaning
 * every type. Each needs catalog.manage.
 */
final class CustomFields
{
    /** The records of each of the core's targets. */
    private const RECORDS = ['equipment' => Asset::class, 'vendor' => Vendor::class, 'location' => Location::class, 'virtual_machine' => VirtualMachine::class];

    /**
     * @param  array<string, mixed>  $data  label, help, kind, applies_to (on an add; equipment by default), options,
     *                                      asset_type_ids (integer keys, for an equipment field; none for every type;
     *                                      replaces its types), required
     */
    public function save(?Actor $actor, ?AssetField $field, array $data): AssetField
    {
        Authorize::to($actor, 'catalog.manage');

        $data = Arr::only($data, $field === null
            ? ['label', 'help', 'kind', 'applies_to', 'options', 'asset_type_ids', 'required']
            : ['label', 'help', 'kind', 'options', 'asset_type_ids', 'required']);
        if ($field === null) {
            $data['applies_to'] = filled($data['applies_to'] ?? null) ? $data['applies_to'] : 'equipment';
        }
        $appliesTo = $field?->applies_to ?? $data['applies_to'];
        $kind = array_key_exists('kind', $data) ? FieldKind::tryFrom((string) $data['kind']) : $field?->kind;
        $changesKind = $field !== null && $kind !== null && $kind !== $field->kind;
        $sometimes = $field === null ? [] : ['sometimes'];
        $targets = app(CustomFieldTargets::class);

        Validator::make($data, [
            'label' => [...$sometimes, 'required', 'string', 'max:100'],
            'help' => ['nullable', 'string', 'max:255'],
            'kind' => [...$sometimes, 'required', Rule::enum(FieldKind::class),
                fn (string $attribute, mixed $value, \Closure $fail) => $kind === null || $kind->allowedOn((string) $appliesTo) || $fail('Only locations can have an Employee field.'),
                fn (string $attribute, mixed $value, \Closure $fail) => $changesKind && ($fixed = self::kindFixed($field)) !== null && $fail($fixed)],
            'options' => [...($changesKind ? [] : $sometimes), $kind === FieldKind::Select ? 'required' : 'nullable', 'array'],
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

        if ($changesKind) {
            $field->changeKind($kind);
            // Choices belong to a list alone.
            $data['options'] = $kind === FieldKind::Select ? $data['options'] : null;
        }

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
     * Why a field's kind cannot change, or null while it can: no record has a value for it, in any client, archived
     * records included.
     */
    public static function kindFixed(AssetField $field): ?string
    {
        $model = self::RECORDS[$field->applies_to] ?? null;

        return match (true) {
            $model === null => 'A field for '.app(CustomFieldTargets::class)->label($field->applies_to).' keeps the kind it was added with.',
            $model::withoutGlobalScope(OrganizationScope::class)->whereNotNull("custom->{$field->key}")->exists() => 'Records already have a value for this field, so its kind cannot change.',
            default => null,
        };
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

    /** The label, or with the first number from 2 that no field for the target has, archived ones included: "Branch manager 2". */
    public static function freeLabel(string $appliesTo, string $label): string
    {
        $free = $label;
        for ($i = 2; AssetField::for($appliesTo)->where('label', $free)->exists(); $i++) {
            $free = "{$label} {$i}";
        }

        return $free;
    }

    public function archive(?Actor $actor, AssetField $field, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');

        $field->forceFill(['archived_at' => $archived ? now() : null])->save();
    }
}

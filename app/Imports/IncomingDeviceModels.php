<?php

namespace App\Imports;

use App\Catalog\DeviceFields;
use App\Catalog\ModelMatch;
use App\Catalog\OwnDeviceModels;
use App\Models\DeviceModel;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Device models as a row carries them: a make TekStacks knows, written as it lists it, and a type by its key or its
 * name. A row is matched to a model the company sees by its make and model name (or one of the model's other names),
 * and only the company's own models that are not sent to a shared library can change. Reads a model's value for a field
 * as a row would carry it, and turns a row's values into what the device model write class takes.
 */
final class IncomingDeviceModels
{
    /** Why a row naming a model the company cannot change is refused. */
    public const LISTED = 'This device model is already listed, so an import cannot change it.';

    private const NUMBERS = ['u_height', 'typical_draw_w', 'max_draw_w', 'poe_budget_w'];

    /**
     * A row's values with its make written as TekStacks lists it and its type as its key, when they name one.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function clean(array $values): array
    {
        if (isset($values['make'])) {
            $key = ModelMatch::key($values['make']);
            $values['make'] = collect(DeviceFields::makes())->first(fn (string $make) => ModelMatch::key($make) === $key) ?? $values['make'];
        }
        if (isset($values['type_key'])) {
            $types = DeviceFields::types();
            $values['type_key'] = isset($types[$values['type_key']]) ? $values['type_key']
                : (collect($types)->search(fn (string $name) => mb_strtolower($name) === mb_strtolower($values['type_key'])) ?: $values['type_key']);
        }

        return $values;
    }

    /**
     * The makes and the types TekStacks knows, by what a row carries, or null for any other field.
     *
     * @return array<string, string>|null
     */
    public static function options(string $field): ?array
    {
        return match ($field) {
            'make' => DeviceFields::makes(),
            'type_key' => DeviceFields::types(),
            default => null,
        };
    }

    /**
     * The rules a row's fields are held to besides their own: a make and type TekStacks knows, and the maker's https page.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $makes = DeviceFields::makes();

        return [
            'make' => [fn (string $attribute, mixed $value, Closure $fail) => isset($makes[$value]) ? null : $fail("TekStacks does not know the make {$value}.")],
            'type_key' => [Rule::in(array_keys(DeviceFields::types()))],
            'datasheet_url' => [DeviceFields::datasheetRule()],
        ];
    }

    /**
     * The source's own id for the model a row names, by its make and model name together.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        return isset($values['make'], $values['model']) ? ['model' => "model:{$values['make']} {$values['model']}"] : [];
    }

    /**
     * The model the company sees under the row's make and model name, and the field it matched on.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?DeviceModel, 1: ?string}
     */
    public static function matching(array $values): array
    {
        $model = app(OwnDeviceModels::class)->existing($values['make'] ?? '', $values['model'] ?? '', app(Tenancy::class)->tenant());

        return [$model, $model === null ? null : 'model'];
    }

    /** Why a row matching the model is refused, or null when the company may change it. */
    public static function refusal(DeviceModel $model): ?string
    {
        return OwnDeviceModels::editable($model, app(Tenancy::class)->tenant()) ? null : self::LISTED;
    }

    /** The company's own model with the key, or null. */
    public static function find(int $tenantId, int $id): ?DeviceModel
    {
        return DeviceModel::query()->where('added_by_company_id', $tenantId)->whereKey($id)->first();
    }

    /** The model's value for a field, as text, or null when it has none. */
    public static function current(DeviceModel $model, string $field): ?string
    {
        $value = $model->getAttribute($field);

        return $value === null ? null : (string) $value;
    }

    /** A value as a person reads it: a type by its name, the rest as is. */
    public static function shown(string $field, ?string $value): ?string
    {
        return $field === 'type_key' && $value !== null ? (DeviceFields::types()[$value] ?? $value) : $value;
    }

    /** Whether a row's value says what the model already holds: a make written another way, or a number. */
    public static function same(string $field, ?string $old, string $new): bool
    {
        return $old !== null && match (true) {
            $field === 'make' => ModelMatch::key($old) === ModelMatch::key($new),
            in_array($field, self::NUMBERS, true) => is_numeric($old) && is_numeric($new) && (float) $old === (float) $new,
            default => false,
        };
    }

    /**
     * Device models name no list values of their own.
     *
     * @param  array<string, array{old: ?string, new: ?string}>  $values
     * @return list<array{0: string, 1: string}>
     */
    public static function unlisted(array $values): array
    {
        return [];
    }

    /**
     * A row's values as the device model write class takes them.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, ?string>
     *
     * @throws ValidationException when the model is no longer the company's to change
     */
    public static function toWrite(array $values, ?DeviceModel $model): array
    {
        if ($model !== null && ! OwnDeviceModels::editable($model, app(Tenancy::class)->tenant())) {
            throw ValidationException::withMessages(['model' => self::LISTED]);
        }

        return $values;
    }
}

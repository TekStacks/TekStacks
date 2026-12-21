<?php

namespace App\Catalog;

use App\Assets\FieldKind;
use App\Models\AssetField;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Custom field values kept by key in a record's `custom` column: the rules a value is checked against, how stored
 * values merge with given ones, the form component for a field and the rows a page shows. Equipment, vendors, locations
 * and virtual machines share it.
 */
final class CustomValues
{
    /**
     * @return Collection<int, AssetField> The current fields for vendors, locations or virtual machines, in their
     *                                     order.
     */
    public static function fields(string $appliesTo): Collection
    {
        return AssetField::active()->for($appliesTo)->orderBy('sort')->orderBy('label')->get();
    }

    /**
     * The rules for `custom.{key}` of each field.
     *
     * @param  iterable<AssetField>  $fields
     * @return array<string, list<mixed>>
     */
    public static function rules(iterable $fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $required = $field->required && $field->kind !== FieldKind::Boolean;
            $rules["custom.{$field->key}"] = [$required ? 'required' : 'nullable', ...match ($field->kind) {
                FieldKind::LongText => ['string', 'max:65535'],
                FieldKind::Number => ['numeric'],
                FieldKind::Date => ['date'],
                FieldKind::Boolean => ['boolean'],
                FieldKind::Select => [Rule::in($field->options ?? [])],
                FieldKind::Text => ['string', 'max:255'],
            }];
        }

        return $rules;
    }

    /**
     * Stored values with the given ones laid over them, empty ones dropped. Values of fields not given (archived, or
     * not on the form) are kept.
     *
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, mixed>|null  $given
     * @return array<string, mixed>|null
     */
    public static function merge(?array $stored, ?array $given): ?array
    {
        return array_filter([...($stored ?? []), ...($given ?? [])], fn ($v) => $v !== null && $v !== '') ?: null;
    }

    /**
     * Refuses a key that is no field for vendors, locations or virtual machines (archived ones count, so their values
     * are kept).
     *
     * @param  array<string, mixed>|null  $values
     */
    public static function assertKnown(string $appliesTo, ?array $values): void
    {
        $given = array_keys(array_filter($values ?? [], fn ($v) => $v !== null && $v !== ''));
        $unknown = array_diff($given, AssetField::for($appliesTo)->pluck('key')->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['custom' => 'Not a custom field here: '.implode(', ', $unknown).'.']);
        }
    }

    /** The form component for one field, named `custom.{key}`. */
    public static function component(AssetField $field): Component
    {
        $name = "custom.{$field->key}";

        $component = match ($field->kind) {
            FieldKind::LongText => Textarea::make($name)->rows(2)->columnSpan(2),
            FieldKind::Number => TextInput::make($name)->numeric(),
            FieldKind::Date => DatePicker::make($name),
            FieldKind::Boolean => Toggle::make($name)->inline(false),
            FieldKind::Select => Select::make($name)->options(array_combine($field->options ?? [], $field->options ?? [])),
            FieldKind::Text => TextInput::make($name)->maxLength(255),
        };

        return $component->label($field->label)->helperText($field->help)->required($field->required && $field->kind !== FieldKind::Boolean);
    }

    /** A Custom fields section for a vendor, location or virtual machine form, hidden while there are none. */
    public static function section(string $appliesTo): Section
    {
        $fields = self::fields($appliesTo);

        return Section::make('Custom fields')->compact()->columns(2)->visible($fields->isNotEmpty())
            ->schema($fields->map(fn (AssetField $field) => self::component($field))->all());
    }

    /**
     * What a page shows: each field with a value, archived ones marked.
     *
     * @param  array<string, mixed>|null  $values
     * @return list<array{label: string, value: string}>
     */
    public static function rows(string $appliesTo, ?array $values): array
    {
        if (blank($values)) {
            return [];
        }

        return AssetField::for($appliesTo)->orderBy('sort')->orderBy('label')->get()
            ->map(fn (AssetField $field) => ($shown = $field->display($values[$field->key] ?? null)) === null ? null
                : ['label' => $field->label.($field->archived_at ? ' (archived)' : ''), 'value' => $shown])
            ->filter()->values()->all();
    }
}

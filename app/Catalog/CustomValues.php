<?php

namespace App\Catalog;

use App\Assets\FieldKind;
use App\Models\AssetField;
use App\Models\Employee;
use App\People\NewEmployeeForm;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
     * The rules for `custom.{key}` of each field; an archived field is never required.
     *
     * @param  iterable<AssetField>  $fields
     * @param  int|null  $organizationId  the record's client, whose employees an Employee field may name; without one it
     *                                    may name nobody
     * @return array<string, list<mixed>>
     */
    public static function rules(iterable $fields, ?int $organizationId = null): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $required = $field->required && $field->kind !== FieldKind::Boolean && $field->archived_at === null;
            $rules["custom.{$field->key}"] = [$required ? 'required' : 'nullable', ...match ($field->kind) {
                FieldKind::LongText => ['string', 'max:65535'],
                FieldKind::Number => ['numeric'],
                FieldKind::Date => ['date'],
                FieldKind::Boolean => ['boolean'],
                FieldKind::Select => [Rule::in($field->options ?? [])],
                FieldKind::Text => ['string', 'max:255'],
                FieldKind::Employee => ['bail', 'string', fn (string $attribute, mixed $value, \Closure $fail) => ($organizationId !== null
                    && self::employees($organizationId)->where('public_id', $value)->value('public_id') === $value) || $fail('Pick one of '.(app(Tenancy::class)->tenant()->managesClients() ? 'this client\'s' : 'your').' employees.')],
            }];
        }

        return $rules;
    }

    /**
     * The Employee fields, archived ones included, whose stored value the given ones change.
     *
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, mixed>|null  $given
     * @return Collection<int, AssetField>
     */
    public static function employeeChanges(string $appliesTo, ?array $stored, ?array $given): Collection
    {
        $value = fn (?array $values, AssetField $field) => ($values[$field->key] ?? null) === '' ? null : ($values[$field->key] ?? null);

        return AssetField::for($appliesTo)->where('kind', FieldKind::Employee)->whereIn('key', array_keys($given ?? []))->get()
            ->filter(fn (AssetField $field) => $value($given, $field) !== $value($stored, $field))->values();
    }

    /** @return Builder<Employee> the client's employees, whichever client is being worked in */
    private static function employees(int $organizationId): Builder
    {
        return Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId);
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

    /**
     * The form component for one field, named `custom.{key}`.
     *
     * @param  int|null  $organizationId  the record's client, whose employees an Employee field offers
     * @param  mixed  $current  the value the record holds now
     * @param  int|null  $locationId  the record's location, where an employee added from an Employee field is placed
     */
    public static function component(AssetField $field, ?int $organizationId = null, mixed $current = null, ?int $locationId = null): Component
    {
        $name = "custom.{$field->key}";

        $component = match ($field->kind) {
            FieldKind::LongText => Textarea::make($name)->rows(2)->columnSpan(2),
            FieldKind::Number => TextInput::make($name)->numeric(),
            FieldKind::Date => DatePicker::make($name),
            FieldKind::Boolean => Toggle::make($name)->inline(false),
            FieldKind::Select => Select::make($name)->options(array_combine($field->options ?? [], $field->options ?? [])),
            FieldKind::Text => TextInput::make($name)->maxLength(255),
            FieldKind::Employee => self::employeeSelect($name, $organizationId, $current, $locationId),
        };
        $locked = $field->kind === FieldKind::Employee && ! self::seesEmployees();

        return $component->label($field->label)->helperText($locked ? 'Only someone who can see employees can change this.' : $field->help)->required($field->required && $field->kind !== FieldKind::Boolean);
    }

    /**
     * Picks one of the client's current employees by public id, or keeps the one named now, who may have left. Someone
     * who cannot see employees sees only the name and cannot change it. Someone who may add employees can add one here;
     * without a location yet, the new employee is listed in the form's `new_employees`.
     */
    private static function employeeSelect(string $name, ?int $organizationId, mixed $current, ?int $locationId): Select
    {
        $sees = self::seesEmployees();

        return Select::make($name)->placeholder('None')->searchable()->disabled(! $sees)
            ->options(fn () => $organizationId === null ? [] : self::employees($organizationId)
                ->where(fn (Builder $query) => $query->where('public_id', $current)->when($sees, fn (Builder $query) => $query->orWhere('account_enabled', true)))
                ->orderBy('name')->get()->mapWithKeys(fn (Employee $employee) => [$employee->public_id => self::optionLabel($employee)])->all())
            ->createOptionModalHeading('Add an employee')
            ->createOptionForm($sees && $organizationId !== null ? NewEmployeeForm::fields($organizationId) : null)
            ->createOptionUsing(function (array $data, Get $get, Set $set) use ($locationId) {
                $employee = NewEmployeeForm::add($data, $locationId);
                if ($locationId === null) {
                    $set('new_employees', [...($get('new_employees') ?? []), $employee->public_id]);
                }

                return $employee->public_id;
            });
    }

    /** An employee in a list to pick from: for someone who cannot see employees, only the name. */
    private static function optionLabel(Employee $employee): string
    {
        return self::seesEmployees()
            ? $employee->name.($employee->job_title ? ', '.$employee->job_title : '').($employee->account_enabled ? '' : ' (left)')
            : $employee->name;
    }

    private static function seesEmployees(): bool
    {
        return (bool) auth()->user()?->can('employees.view');
    }

    /**
     * A Custom fields section for a vendor, location or virtual machine form, hidden while there are none.
     *
     * @param  int|null  $organizationId  the record's client, whose employees an Employee field offers
     * @param  array<string, mixed>|null  $values  the values the record holds now
     * @param  int|null  $locationId  the record's location, where an employee added from an Employee field is placed
     */
    public static function section(string $appliesTo, ?int $organizationId = null, ?array $values = null, ?int $locationId = null): Section
    {
        $fields = self::fields($appliesTo);

        return Section::make('Custom fields')->compact()->columns(2)->visible($fields->isNotEmpty())
            ->schema($fields->map(fn (AssetField $field) => self::component($field, $organizationId, $values[$field->key] ?? null, $locationId))->all());
    }

    /**
     * Who the Employee fields name: every current field, with no employee while it names nobody, and each archived one
     * that names someone, marked. A page shows each as a contact card.
     *
     * @param  array<string, mixed>|null  $values
     * @return list<array{label: string, employee: ?Employee}>
     */
    public static function employeeCards(string $appliesTo, ?array $values): array
    {
        $fields = AssetField::for($appliesTo)->where('kind', FieldKind::Employee)->orderBy('sort')->orderBy('label')->get();
        $employees = Employee::withoutGlobalScope(OrganizationScope::class)->whereIn('public_id', $fields->map(fn (AssetField $field) => $values[$field->key] ?? null)->filter())
            ->get()->keyBy('public_id');

        return $fields->filter(fn (AssetField $field) => $field->archived_at === null || $employees->has($values[$field->key] ?? ''))
            ->map(fn (AssetField $field) => ['label' => self::label($field), 'employee' => $employees->get($values[$field->key] ?? '')])->values()->all();
    }

    /**
     * Who the Employee fields name on many records, archived fields included, read in two queries.
     *
     * @param  Collection<array-key, array<string, mixed>|null>  $values  each record's values
     * @return Collection<array-key, Collection<string, Employee|null>> the employee by field key, for each record under
     *                                                                  its own key; null when the value names nobody on file
     */
    public static function employeesNamed(string $appliesTo, Collection $values): Collection
    {
        $fields = AssetField::for($appliesTo)->where('kind', FieldKind::Employee)->pluck('key')->all();
        $named = $values->map(fn (?array $custom) => collect($custom)->only($fields));
        $employees = Employee::withoutGlobalScope(OrganizationScope::class)->whereIn('public_id', $named->flatten()->unique())->get()->keyBy('public_id');

        return $named->map(fn (Collection $ids) => $ids->map(fn (mixed $id) => is_string($id) ? $employees->get($id) : null));
    }

    /**
     * A table column for each current Employee field, off until someone shows it: who the record names, linked and
     * marked when they left, or only the name for someone who cannot see employees. The table's query goes through
     * withEmployees().
     *
     * @return list<TextColumn>
     */
    public static function employeeColumns(string $appliesTo): array
    {
        return self::fields($appliesTo)->where('kind', FieldKind::Employee)->map(function (AssetField $field) {
            $named = fn (Model $entry): ?Employee => $entry->getRelation('customEmployees')->get($field->key);

            return TextColumn::make("custom.{$field->key}")->label($field->label)->placeholder('None')
                ->state(fn (Model $entry) => $named($entry)?->name)
                ->description(fn (Model $entry) => self::seesEmployees() && $named($entry)?->account_enabled === false ? 'Left' : null)
                ->url(fn (Model $entry) => self::seesEmployees() && ($employee = $named($entry)) ? route('employees.show', $employee) : null)
                ->toggleable(isToggledHiddenByDefault: true);
        })->values()->all();
    }

    /**
     * A table filter for each current Employee field, by public id: the people the table's records name in it.
     *
     * @param  class-string<Model>  $model  the table's model
     * @return list<SelectFilter>
     */
    public static function employeeFilters(string $appliesTo, string $model): array
    {
        return self::fields($appliesTo)->where('kind', FieldKind::Employee)->map(fn (AssetField $field) => SelectFilter::make("employee_{$field->key}")
            ->label($field->label)->searchable()
            ->options(fn () => Employee::withoutGlobalScope(OrganizationScope::class)
                ->whereIn('public_id', $model::query()->whereNotNull("custom->{$field->key}")->pluck('custom')->pluck($field->key)->unique())
                ->orderBy('name')->get()->mapWithKeys(fn (Employee $employee) => [$employee->public_id => self::optionLabel($employee)])->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, mixed $id) => $query->where("custom->{$field->key}", $id))))
            ->values()->all();
    }

    /**
     * The query, with who the Employee fields name set on each record it returns as `customEmployees`, by field key.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function withEmployees(string $appliesTo, Builder $query): Builder
    {
        return $query->afterQuery(function (Collection $rows) use ($appliesTo) {
            $records = $rows->whereInstanceOf(Model::class)->toBase();
            $named = self::employeesNamed($appliesTo, $records->map(fn (Model $record) => $record->getAttribute('custom')));
            $records->each(fn (Model $record, int|string $key) => $record->setRelation('customEmployees', $named[$key]));
        });
    }

    /** A field's label on a page, marked when the field is archived. */
    private static function label(AssetField $field): string
    {
        return $field->label.($field->archived_at ? ' (archived)' : '');
    }

    /**
     * What a page shows: each field with a value, archived ones marked. Employee fields are left to employeeCards().
     *
     * @param  array<string, mixed>|null  $values
     * @return list<array{label: string, value: string}>
     */
    public static function rows(string $appliesTo, ?array $values): array
    {
        if (blank($values)) {
            return [];
        }

        return AssetField::for($appliesTo)->where('kind', '!=', FieldKind::Employee)->orderBy('sort')->orderBy('label')->get()
            ->map(fn (AssetField $field) => ($shown = $field->display($values[$field->key] ?? null)) === null ? null
                : ['label' => self::label($field), 'value' => $shown])
            ->filter()->values()->all();
    }
}

<?php

namespace App\Catalog;

use App\Assets\FieldKind;
use App\Auth\Actor;
use App\Models\AssetField;
use App\Models\Employee;
use App\Models\Location;
use App\People\Employees;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Text;

/**
 * The location form, shared by Configure's Locations and the location's own page: its name, address, map position
 * (latitude and longitude entered by hand), labeled phone and fax numbers, notes and custom fields.
 * Each Employee field names one of the client's employees; someone not yet an employee is added
 * from the form through Employees, at this location.
 */
final class LocationForm
{
    /** @return list<Component> */
    public static function fields(?Location $location = null): array
    {
        $organizationId = $location?->organization_id ?? app(Tenancy::class)->organization()->getKey();

        return [
            TextInput::make('name')->required()->maxLength(120)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($location) {
                    if (Location::where('name', trim((string) $value))->whereKeyNot($location?->getKey() ?? 0)->exists()) {
                        $fail('That is already on the list.');
                    }
                }),
            Fieldset::make('Address')->columns(2)->schema([
                TextInput::make('address_line1')->label('Street address')->maxLength(255)->columnSpanFull(),
                TextInput::make('address_line2')->label('Address line 2')->maxLength(255)->placeholder('Suite, floor or building')->columnSpanFull(),
                TextInput::make('city')->maxLength(120),
                TextInput::make('region')->label('State or region')->maxLength(120),
                TextInput::make('postal_code')->label('Postal code')->maxLength(20),
                TextInput::make('country')->maxLength(120),
            ]),
            Fieldset::make('Map position')->columns(2)->schema([
                Text::make('TekStacks places the location on the street map from its address. When it cannot find the address, enter the latitude and longitude here: the map uses them and keeps them when the address changes. Clear both to look the address up again.')->columnSpanFull(),
                TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90)->requiredWith('longitude')->placeholder('40.6936'),
                TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180)->requiredWith('latitude')->placeholder('-89.589'),
            ]),
            Repeater::make('phones')->label('Phone and fax numbers')->addActionLabel('Add number')->defaultItems(0)->reorderable()
                ->maxItems(Location::MAX_PHONES)->itemLabel(fn (array $state) => self::phoneLabel($state))->columns(12)->schema([
                    TextInput::make('label')->datalist(Location::PHONE_LABELS)->placeholder('Main')->maxLength(30)->columnSpan(4),
                    TextInput::make('number')->tel()->required()->maxLength(50)->columnSpan(5),
                    Select::make('kind')->options(Location::PHONE_KINDS)->default('phone')->required()->selectablePlaceholder(false)->columnSpan(3),
                ]),
            Hidden::make('new_employees'),
            Textarea::make('notes')->rows(2),
            CustomValues::section('location', $organizationId, $location?->custom, $location?->getKey()),
        ];
    }

    /** What the form fills on an edit: only the fields it edits. @return array<string, mixed> */
    public static function fill(Location $location): array
    {
        return [...$location->only(['name', ...Location::DETAILS]), 'phones' => array_values($location->phones ?? []), 'custom' => $location->custom ?? []];
    }

    /**
     * After the form's location is saved: employees added from the form while adding the location had no location yet,
     * so each one an Employee field names gets this one.
     *
     * @param  array<string, mixed>  $data
     */
    public static function placeNewEmployees(?Actor $actor, Location $location, array $data): void
    {
        $added = $data['new_employees'] ?? [];
        if (blank($added)) {
            return;
        }
        $fields = AssetField::for('location')->where('kind', FieldKind::Employee)->pluck('key');
        $named = collect($location->custom)->only($fields)->values();
        Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $location->organization_id)
            ->whereIn('public_id', $named->intersect($added))->whereNull('location_id')
            ->get()->each(fn (Employee $employee) => app(Employees::class)->save($actor, $employee, ['location_id' => $location->getKey()]));
    }

    /** A number's row label: "Main: 555 0100", the number alone with no label, "New number" before one is typed. */
    private static function phoneLabel(array $state): string
    {
        $number = trim((string) ($state['number'] ?? ''));
        $label = trim((string) ($state['label'] ?? ''));

        return match (true) {
            $number === '' => 'New number',
            $label === '' => $number,
            default => "{$label}: {$number}",
        };
    }
}

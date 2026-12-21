<?php

namespace App\Catalog;

use App\Auth\Actor;
use App\Features\Feature;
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
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;

/**
 * The location form, shared by Configure's Locations and the location's own page: its name, address, map position
 * (latitude and longitude entered by hand), labeled phone and fax numbers, branch manager, notes and custom fields. The branch manager is one of the client's employees; someone
 * not yet an employee is added from the form through Employees, as Branch Manager at this location.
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
            self::manager($location, $organizationId),
            Hidden::make('new_manager'),
            Textarea::make('notes')->rows(2),
            CustomValues::section('location'),
        ];
    }

    /** What the form fills on an edit: only the fields it edits. @return array<string, mixed> */
    public static function fill(Location $location): array
    {
        return [...$location->only(['name', ...Location::DETAILS]), 'phones' => array_values($location->phones ?? []), 'custom' => $location->custom ?? []];
    }

    /**
     * After the form's location is saved: a branch manager added from the form while adding the location had no
     * location yet, so they get this one.
     *
     * @param  array<string, mixed>  $data
     */
    public static function placeNewManager(?Actor $actor, Location $location, array $data): void
    {
        if (blank($data['new_manager'] ?? null) || $location->manager_employee_id === null) {
            return;
        }
        $manager = Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $location->organization_id)
            ->whereKey($location->manager_employee_id)->where('public_id', (string) $data['new_manager'])->whereNull('location_id')->first();
        if ($manager !== null) {
            app(Employees::class)->save($actor, $manager, ['location_id' => $location->getKey()]);
        }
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

    private static function manager(?Location $location, int $organizationId): Select
    {
        $user = auth()->user();

        return Select::make('manager_employee_id')->label('Branch manager')->placeholder('None')->searchable()
            ->visible(fn () => auth()->user()->can('employees.view'))
            ->options(fn () => Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                ->where(fn ($q) => $q->where('account_enabled', true)->when($location?->manager_employee_id, fn ($q, $id) => $q->orWhere('id', $id)))
                ->orderBy('name')->get()->mapWithKeys(fn (Employee $e) => [$e->public_id => $e->name.($e->job_title ? ', '.$e->job_title : '')]))
            ->publicIds(Employee::class)
            ->helperText('One of the people who work here. Someone not in TekStacks yet can be added as an employee.')
            ->createOptionModalHeading('Add a branch manager')
            ->createOptionForm($user?->can('employees.manage') && ! app(Tenancy::class)->viewingAllOrganizations() ? [
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->maxLength(255)
                    ->rule(fn () => fn (string $attribute, mixed $value, Closure $fail) => blank($value)
                        || ! Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->where('email', Str::lower(trim($value)))->exists()
                        || $fail('Someone here already has that email.')),
                TextInput::make('job_title')->label('Job title')->default('Branch Manager')->maxLength(255),
                Grid::make(2)->schema([
                    TextInput::make('phone')->label('Desk phone')->tel()->maxLength(40),
                    TextInput::make('mobile')->tel()->maxLength(40),
                ]),
                Toggle::make('start_onboarding')->label('Start onboarding')->helperText('Starts an onboarding checklist for them.')
                    ->default(fn () => (bool) (app(Tenancy::class)->tenant()->settings['onboard_auto'] ?? false))
                    ->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::Checklists) && auth()->user()->can('checklists.manage')),
            ] : null)
            ->createOptionUsing(function (array $data, Set $set) use ($location) {
                [$employee] = app(Employees::class)->add(auth()->user(), [
                    'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'mobile' => $data['mobile'] ?? null,
                    'job_title' => filled($data['job_title'] ?? null) ? $data['job_title'] : 'Branch Manager', 'location_id' => $location?->getKey(),
                ], (bool) ($data['start_onboarding'] ?? false));
                if ($location === null) {
                    $set('new_manager', $employee->public_id);
                }

                return $employee->public_id;
            });
    }
}

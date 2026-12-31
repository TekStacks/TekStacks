<?php

namespace App\People;

use App\Features\Feature;
use App\Models\Employee;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Str;

/** The short form a select of employees offers for someone who is not an employee yet, and adding them from it. */
final class NewEmployeeForm
{
    /**
     * @param  int  $organizationId  the client the employee joins
     * @return list<Component>|null null for someone who may not add employees
     */
    public static function fields(int $organizationId): ?array
    {
        if (! auth()->user()?->can('employees.manage')) {
            return null;
        }

        return [
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->maxLength(255)
                ->rule(fn () => fn (string $attribute, mixed $value, Closure $fail) => blank($value)
                    || ! Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->where('email', Str::lower(trim($value)))->exists()
                    || $fail('Someone here already has that email.')),
            TextInput::make('job_title')->label('Job title')->maxLength(255),
            Grid::make(2)->schema([
                TextInput::make('phone')->label('Desk phone')->tel()->maxLength(40),
                TextInput::make('mobile')->tel()->maxLength(40),
            ]),
            Toggle::make('start_onboarding')->label('Start onboarding')->helperText('Starts an onboarding checklist for them.')
                ->default(fn () => (bool) (app(Tenancy::class)->tenant()->settings['onboard_auto'] ?? false))
                ->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::Checklists) && auth()->user()->can('checklists.manage')),
        ];
    }

    /**
     * Adds the employee through Employees.
     *
     * @param  array<string, mixed>  $data  what the form holds
     * @param  int|null  $locationId  the location they are placed at
     */
    public static function add(array $data, ?int $locationId): Employee
    {
        [$employee] = app(Employees::class)->add(auth()->user(), [
            'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'mobile' => $data['mobile'] ?? null,
            'job_title' => $data['job_title'] ?? null, 'location_id' => $locationId,
        ], (bool) ($data['start_onboarding'] ?? false));

        return $employee;
    }
}

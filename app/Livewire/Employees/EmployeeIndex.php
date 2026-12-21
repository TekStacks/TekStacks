<?php

namespace App\Livewire\Employees;

use App\Actions\ImportEmployees;
use App\Catalog\OrganizationLists;
use App\Features\Feature;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\People\Employees;
use App\Slots\Slot;
use App\Slots\SlotRegistry;
use App\Support\RowActions;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The people equipment is assigned to. Viewing needs people.view, adding,
 * editing and importing people.manage. Packages add sections above the table (Slot::Employees).
 */
#[Layout('layouts::tenant')]
#[Title('Employees')]
class EmployeeIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function fields(?Employee $employee = null): array
    {
        return [
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->maxLength(255)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($employee) {
                    $organizationId = $employee?->organization_id ?? app(Tenancy::class)->organization()->getKey();

                    if (filled($value) && Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                        ->where('email', Str::lower(trim($value)))->whereKeyNot($employee?->getKey() ?? 0)->exists()) {
                        $fail('Someone here already has that email.');
                    }
                }),
            Select::make('location_id')->label('Location')->searchable()
                ->options(fn () => Location::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Location::class)
                ->createOptionForm(auth()->user()->can('catalog.manage') ? [TextInput::make('name')->required()->maxLength(120)] : null)
                ->createOptionUsing(fn (array $data) => app(OrganizationLists::class)->named(auth()->user(), Location::class, $data['name'])->public_id),
            Select::make('department_id')->label('Department')->searchable()
                ->options(fn () => Department::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Department::class)
                ->createOptionForm(auth()->user()->can('catalog.manage') ? [TextInput::make('name')->required()->maxLength(120)] : null)
                ->createOptionUsing(fn (array $data) => app(OrganizationLists::class)->named(auth()->user(), Department::class, $data['name'])->public_id),
            TextInput::make('job_title')->label('Job title')->maxLength(255),
            Grid::make(3)->schema([
                TextInput::make('phone')->label('Desk phone')->tel()->maxLength(40),
                TextInput::make('mobile')->label('Mobile')->tel()->maxLength(40),
                TextInput::make('extension')->label('Extension')->maxLength(20),
            ]),
            Toggle::make('is_contractor')->label('Contractor')->helperText('Someone from outside the company, such as a consultant or temp.'),
        ];
    }

    public function table(Table $table): Table
    {
        $canManage = fn () => auth()->user()->can('create', Employee::class) && ! app(Tenancy::class)->viewingAllOrganizations();

        return $table
            ->query(Employee::query()->with(['organization', 'department', 'location']))
            ->description(fn () => app(Tenancy::class)->viewingAllOrganizations() ? 'Every client. Pick one in the switcher to add employees.' : null)
            ->defaultSort('name')
            ->recordUrl(fn (Employee $employee) => route('employees.show', $employee))
            ->columns([
                TextColumn::make('organization.name')->label('Client')->sortable()
                    ->visible(fn () => app(Tenancy::class)->viewingAllOrganizations()),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(['email', 'former_email'])->sortable()->placeholder('No email')
                    // A leaver whose email was released for someone new shows the address they had.
                    ->description(fn (Employee $e) => $e->former_email !== null ? 'Formerly '.$e->former_email : null),
                TextColumn::make('location.name')->label('Location')->sortable()->placeholder('None'),
                TextColumn::make('department.name')->label('Department')->sortable(),
                TextColumn::make('job_title')->label('Job title')->toggleable(),
                TextColumn::make('phone')->label('Phone')->toggleable()
                    ->state(fn (Employee $e) => implode(', ', array_filter([$e->phone, $e->extension ? 'ext. '.$e->extension : null, $e->mobile ? $e->mobile.' (mobile)' : null])) ?: null)
                    ->placeholder('None'),
                TextColumn::make('is_contractor')->label('Type')->badge()->toggleable()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Contractor' : 'Staff')
                    ->color(fn (bool $state) => $state ? 'warning' : 'gray'),
                TextColumn::make('account_enabled')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Current' : 'Left')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('account_enabled')->label('Employees who left')
                    ->placeholder('Hide employees who left')->trueLabel('Only current')->falseLabel('Only employees who left')
                    ->queries(
                        true: fn (Builder $query) => $query->current(),
                        false: fn (Builder $query) => $query->where('account_enabled', false),
                        blank: fn (Builder $query) => $query->current(),
                    ),
            ])
            ->headerActions([
                Action::make('import')->label('Import CSV')->color('gray')->icon('heroicon-o-arrow-up-tray')
                    ->visible($canManage)
                    ->modalDescription('A header row with a name column, plus any of email, location, department, job_title, phone, mobile and extension. A row whose email is already here updates that employee, and a location or department not in the list is added to it.')
                    ->schema([
                        FileUpload::make('file')->label('CSV file')->required()->storeFiles(false)
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(2048),
                    ])
                    ->action(function (array $data, ImportEmployees $import) {
                        /** @var TemporaryUploadedFile $file */
                        $file = $data['file'];
                        $result = $import(auth()->user(), $file->getRealPath());

                        Notification::make()
                            ->title("Added {$result['added']}, updated {$result['updated']}")
                            ->body($result['skipped'] ? 'Skipped: '.implode(' ', $result['skipped']) : null)
                            ->{$result['skipped'] ? 'warning' : 'success'}()
                            ->persistent((bool) $result['skipped'])
                            ->send();
                    }),
                Action::make('create')->label('Add employee')
                    ->visible($canManage)
                    ->schema([
                        ...self::fields(),
                        Toggle::make('start_onboarding')->label('Start onboarding')
                            ->helperText('Starts an onboarding checklist for them.')
                            ->default(fn () => (bool) (app(Tenancy::class)->tenant()->settings['onboard_auto'] ?? false))
                            ->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::Checklists) && auth()->user()->can('checklists.manage')),
                    ])
                    ->action(function (array $data) {
                        [, $checklist] = app(Employees::class)->add(auth()->user(), Arr::except($data, 'start_onboarding'), (bool) ($data['start_onboarding'] ?? false));
                        Notification::make()->title("{$data['name']} added")->body($checklist ? 'Onboarding started.' : null)->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->icon('heroicon-o-pencil-square')
                    ->visible(fn (Employee $employee) => auth()->user()->can('update', $employee))
                    ->schema(fn (Employee $employee) => [
                        ...self::fields($employee),
                        Toggle::make('account_enabled')->label('Still here')->helperText('Turn off when someone leaves. Their history is kept.'),
                    ])
                    ->fillForm(fn (Employee $employee) => $employee->only(['name', 'email', 'location_id', 'department_id', 'job_title', 'phone', 'mobile', 'extension', 'is_contractor', 'account_enabled']))
                    ->action(function (Employee $employee, array $data) {
                        app(Employees::class)->save(auth()->user(), $employee, $data);
                        Notification::make()->title('Saved')->success()->send();
                    }),
            ]))
            ->emptyStateHeading('No employees yet')
            ->emptyStateDescription('Add the employees you hand equipment to, or import them from a CSV.');
    }

    /** A section a package adds can change employees; the table shows them as they are now. */
    #[On('employees-changed')]
    public function refreshEmployees(): void {}

    public function render(): View
    {
        return view('livewire.employees.index', [
            'sections' => app(SlotRegistry::class)->sections([Slot::Employees], auth()->user()),
        ]);
    }
}

<?php

namespace App\Livewire\Configure;

use App\Catalog\CustomValues;
use App\Catalog\LocationForm;
use App\Catalog\OrganizationLists;
use App\Features\Feature;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Accessory;
use App\Models\Department;
use App\Models\Location;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Locations and departments: the same flat list per organization, so one
 * page serves both. Needs catalog.manage (checked by the route).
 */
#[Layout('layouts::tenant')]
class OrganizationListIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    private const LISTS = [
        'locations' => ['model' => Location::class, 'title' => 'Locations', 'one' => 'location', 'used' => 'equipment'],
        'departments' => ['model' => Department::class, 'title' => 'Departments', 'one' => 'department', 'used' => 'employees'],
        'accessories' => ['model' => Accessory::class, 'title' => 'Accessories', 'one' => 'accessory', 'used' => null],
    ];

    #[Locked]
    public string $list;

    public function mount(string $list): void
    {
        abort_unless(isset(self::LISTS[$list]), 404);
        $this->list = $list;
    }

    /** @return array{model: class-string<Model>, title: string, one: string, used: ?string} */
    private function config(): array
    {
        return self::LISTS[$this->list];
    }

    private function nameField(?Model $entry = null): TextInput
    {
        $model = $this->config()['model'];

        return TextInput::make('name')->required()->maxLength(120)
            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($model, $entry) {
                if ($model::where('name', trim((string) $value))->whereKeyNot($entry?->getKey() ?? 0)->exists()) {
                    $fail('That is already on the list.');
                }
            });
    }

    public function table(Table $table): Table
    {
        ['model' => $model, 'one' => $one, 'used' => $used] = $this->config();
        // A location's image as a small thumbnail, for those who may see files.
        $images = $model === Location::class && app(Tenancy::class)->tenant()->hasFeature(Feature::Files) && auth()->user()->can('files.view');
        $query = $used ? $model::query()->withCount($used) : $model::query();
        $locations = $model === Location::class;
        if ($locations) {
            $query->withCount(['employees as people_count' => fn (Builder $q) => $q->current()]);
        }
        $employeeColumns = $locations ? CustomValues::employeeColumns('location') : [];
        if ($employeeColumns !== []) {
            CustomValues::withEmployees('location', $query);
        }

        return $table
            ->query($images ? $query->with('image') : $query)
            // Each list keeps its own shown columns, filters and sort.
            ->identifier($this->list)
            ->defaultSort('name')
            ->recordUrl(fn (Model $entry) => $entry instanceof Location ? route('locations.show', $entry) : null)
            ->columns([
                ImageColumn::make('image')->label('')->visible($images)
                    ->state(fn (Model $entry) => $entry instanceof Location && $entry->image ? route('files.image', ['file' => $entry->image, 'thumb' => 1]) : null)
                    ->imageSize(40)->square()->grow(false)->width('4rem')
                    ->extraImgAttributes(['class' => 'rounded object-cover', 'loading' => 'lazy', 'alt' => '']),
                TextColumn::make('name')->searchable()->sortable()
                    ->description(fn (Model $entry) => $entry instanceof Location ? (implode(', ', array_filter([$entry->city, $entry->region], filled(...))) ?: null) : null),
                TextColumn::make("{$used}_count")->label(ucfirst((string) $used))->sortable()->visible($used !== null),
                ...($locations ? [TextColumn::make('people_count')->label('People')->sortable()] : []),
                ...$employeeColumns,
                // Locations are badged only in the archived view; the other lists show every entry's status.
                TextColumn::make('archived_at')->label('Status')->badge()
                    ->visible(fn () => ! $locations || (bool) ($this->getTableFilterState('archived')['value'] ?? false))
                    ->state(fn (Model $entry) => $entry->archived_at ? 'Archived' : 'Active')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
            ])
            ->filters([
                ...($locations ? CustomValues::employeeFilters('location', Location::class) : []),
                TernaryFilter::make('archived')->label('Archived')
                    ->placeholder('Hide archived')->trueLabel('Only archived')->falseLabel('Hide archived')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('archived_at'),
                        false: fn (Builder $query) => $query->whereNull('archived_at'),
                        blank: fn (Builder $query) => $query->whereNull('archived_at'),
                    ),
            ])
            ->headerActions([
                Action::make('create')->label("Add {$one}")
                    ->modalWidth($model === Location::class ? '2xl' : null)
                    ->schema(fn () => $model === Location::class ? LocationForm::fields() : [$this->nameField()])
                    ->action(function (array $data) use ($model) {
                        if ($model === Location::class) {
                            $location = app(OrganizationLists::class)->saveLocation(auth()->user(), null, $data);
                            LocationForm::placeNewEmployees(auth()->user(), $location, $data);
                        } else {
                            app(OrganizationLists::class)->create(auth()->user(), $model, $data['name']);
                        }
                        Notification::make()->title(trim($data['name']).' added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                ...($model === Location::class ? [Action::make('map')->label('View on map')->icon('heroicon-o-map')->color('gray')
                    ->url(fn (Location $entry) => $entry->mapUrl(), shouldOpenInNewTab: true)
                    ->visible(fn (Location $entry) => $entry->mapUrl() !== null)] : []),
                Action::make('rename')->icon('heroicon-o-pencil-square')
                    ->label($model === Location::class ? 'Edit' : 'Rename')
                    ->modalWidth($model === Location::class ? '2xl' : null)
                    ->schema(fn (Model $entry) => $entry instanceof Location ? LocationForm::fields($entry) : [$this->nameField($entry)])
                    ->fillForm(fn (Model $entry) => $entry instanceof Location ? LocationForm::fill($entry) : ['name' => $entry->name])
                    ->action(fn (Model $entry, array $data) => $entry instanceof Location
                        ? app(OrganizationLists::class)->saveLocation(auth()->user(), $entry, $data)
                        : app(OrganizationLists::class)->rename(auth()->user(), $entry, $data['name'])),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('It stops being offered. Whatever already uses it keeps it.')
                    ->visible(fn (Model $entry) => $entry->archived_at === null)
                    ->action(fn (Model $entry) => app(OrganizationLists::class)->archive(auth()->user(), $entry)),
                Action::make('restore')->icon('heroicon-o-arrow-path')
                    ->visible(fn (Model $entry) => $entry->archived_at !== null)
                    ->action(fn (Model $entry) => app(OrganizationLists::class)->archive(auth()->user(), $entry, false)),
            ]))
            ->emptyStateHeading(fn () => $this->narrowed() ? 'Nothing matches' : "No {$this->list} yet")
            ->emptyStateDescription(fn () => $this->narrowed() ? "No {$one} matches this search or these filters." : null);
    }

    /** Whether a search or a filter is narrowing the list. Hiding archived entries, as the list does unasked, is not. */
    private function narrowed(): bool
    {
        return filled($this->getTableSearch())
            || collect($this->getTable()->getFilters())->keys()->contains(fn (string $filter) => (bool) ($this->getTableFilterState($filter)['value'] ?? false));
    }

    public function render(): View
    {
        return view('livewire.configure.list', ['title' => $this->config()['title']])->title($this->config()['title']);
    }
}

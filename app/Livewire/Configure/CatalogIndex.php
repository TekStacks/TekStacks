<?php

namespace App\Livewire\Configure;

use App\Catalog\TypesAndMakes;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Manufacturer;
use App\Support\RowActions;
use App\Tenancy\OrganizationScope;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Configure, Types and Configure, Makes: the built in entries and the
 * company's own, how much equipment uses each, renaming and merging the company's own, and archiving
 * (a built in one is hidden for this company only). Needs catalog.manage.
 */
#[Layout('layouts::tenant')]
class CatalogIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public string $kind;

    public function mount(string $kind): void
    {
        $this->kind = $kind;
    }

    /** @return class-string<AssetType|Manufacturer> */
    private function model(): string
    {
        return $this->kind === 'types' ? AssetType::class : Manufacturer::class;
    }

    private function column(): string
    {
        return $this->kind === 'types' ? 'asset_type_id' : 'manufacturer_id';
    }

    private function noun(): string
    {
        return $this->kind === 'types' ? 'type' : 'make';
    }

    private function nameField(?Model $except = null): TextInput
    {
        $model = $this->model();

        return TextInput::make('name')->required()->maxLength(80)
            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($model, $except) {
                if ($model::where('name', trim((string) $value))->whereKeyNot($except?->getKey() ?? 0)->exists()) {
                    $fail('There is already one with that name. Merge into it instead.');
                }
            });
    }

    /** Equipment of every client using it. */
    private function uses(Model $entry): int
    {
        return Asset::withoutGlobalScope(OrganizationScope::class)->where($this->column(), $entry->getKey())->count();
    }

    public function table(Table $table): Table
    {
        $model = $this->model();

        return $table
            ->query($model::query()->withCount(['assets' => fn ($q) => $q->withoutGlobalScope(OrganizationScope::class)]))
            ->defaultSort(fn ($query) => $this->kind === 'types' ? $query->orderBy('sort')->orderBy('name') : $query->orderBy('name'))
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('tenant_id')->label('')->badge()->color('gray')
                    ->state(fn (Model $entry) => $entry->isBuiltIn() ? 'Built in' : 'Yours'),
                TextColumn::make('assets_count')->label('Equipment'),
                TextColumn::make('archived_at')->label('State')->badge()
                    ->state(fn (Model $entry) => $entry->isArchivedHere() ? ($entry->isBuiltIn() ? 'Hidden' : 'Archived') : 'Active')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                Action::make('create')->label('Add '.$this->noun())
                    ->schema([$this->nameField()])
                    ->action(function (array $data) use ($model) {
                        app(TypesAndMakes::class)->create(auth()->user(), $model, $data['name']);
                        Notification::make()->title(trim($data['name']).' added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('rename')->icon('heroicon-o-pencil-square')
                    ->visible(fn (Model $entry) => ! $entry->isBuiltIn())
                    ->schema(fn (Model $entry) => [$this->nameField($entry)])
                    ->fillForm(fn (Model $entry) => ['name' => $entry->name])
                    ->action(fn (Model $entry, array $data) => app(TypesAndMakes::class)->rename(auth()->user(), $entry, $data['name'])),
                Action::make('merge')->label('Merge into another')->icon('heroicon-o-arrows-pointing-in')
                    ->visible(fn (Model $entry) => ! $entry->isBuiltIn())
                    ->modalDescription(fn (Model $entry) => "Moves everything using {$entry->name} to the one you choose, then removes {$entry->name}. For a duplicate or a typo. The activity log keeps a record.")
                    ->schema(fn (Model $entry) => [Select::make('into')->label('Merge into')->required()->searchable()
                        ->options(fn () => $model::whereKeyNot($entry->getKey())->orderBy('name')->pluck('name', 'public_id'))])
                    ->action(function (Model $entry, array $data) use ($model) {
                        $into = $model::where('public_id', $data['into'])->whereKeyNot($entry->getKey())->firstOrFail();
                        $moved = app(TypesAndMakes::class)->merge(auth()->user(), $entry, $into);
                        Notification::make()->title("Merged into {$into->name}")->body(trans_choice(':count piece of equipment moved|:count pieces of equipment moved', $moved))->success()->send();
                    }),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->label(fn (Model $entry) => $entry->isBuiltIn() ? 'Hide' : 'Archive')
                    ->visible(fn (Model $entry) => ! $entry->isArchivedHere())
                    ->requiresConfirmation()->modalDescription('It stops being offered when adding equipment. Equipment already using it keeps it.')
                    ->action(fn (Model $entry) => app(TypesAndMakes::class)->archive(auth()->user(), $entry)),
                Action::make('restore')->icon('heroicon-o-arrow-path')
                    ->visible(fn (Model $entry) => $entry->isArchivedHere())
                    ->action(fn (Model $entry) => app(TypesAndMakes::class)->archive(auth()->user(), $entry, false)),
            ]));
    }

    public function render(): View
    {
        return view('livewire.configure.catalog')->title($this->kind === 'types' ? 'Types' : 'Makes');
    }
}

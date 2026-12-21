<?php

namespace App\Livewire;

use App\Auth\Permissions;
use App\Auth\RoleManager;
use App\Filament\Action;
use App\Models\Role;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * What each role can do, as defaults the Admin can tweak. Pick a role, tick its
 * permissions, save. Needs users.manage, which only Admins have.
 */
#[Layout('layouts::tenant')]
#[Title('Roles')]
class Roles extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Url]
    public ?string $role = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->can('users.manage'), 403);
        $this->select($this->role);
    }

    private function manager(): RoleManager
    {
        return app(RoleManager::class);
    }

    private function current(): Role
    {
        $tenant = app(Tenancy::class)->tenant();

        return $this->role ? $this->manager()->find($tenant, $this->role) : $this->manager()->roles($tenant)->first();
    }

    public function select(?string $publicId): void
    {
        $this->role = $publicId ?? $this->manager()->roles(app(Tenancy::class)->tenant())->firstWhere('name', 'Manager')?->public_id;
        $held = $this->current()->permissions->pluck('name')->all();
        $this->form->fill(['permissions' => collect(Permissions::details())->map(fn ($group) => array_values(array_intersect(array_keys($group), $this->current()->isAdmin() ? Permissions::all() : $held)))->all()]);
    }

    public function form(Schema $schema): Schema
    {
        $locked = $this->current()->isAdmin();

        return $schema->statePath('data')->components(collect(Permissions::details())->map(fn (array $group, string $title) => Section::make($title)->compact()->schema([
            CheckboxList::make('permissions.'.$title)->hiddenLabel()->columns(2)->bulkToggleable(! $locked)
                ->options(collect($group)->map(fn ($p) => $p['label'])->all())
                ->descriptions(fn () => collect($group)->map(fn ($p, $name) => $this->describe($name, $locked))->filter()->all())
                // Ticking one turns on what it needs (Permissions::requires); RoleManager saves the same set.
                ->live()->afterStateUpdated(fn () => $this->turnOnWhatIsNeeded())
                ->disableOptionWhen(fn (string $value) => $locked || in_array($value, Permissions::adminOnly(), true))
                ->disabled($locked),
        ]))->values()->all());
    }

    /** "Admins only", or what it includes and, on an unlocked role, which ticked permission needs it, one per line. */
    private function describe(string $permission, bool $locked): HtmlString|string|null
    {
        if (in_array($permission, Permissions::adminOnly(), true)) {
            return 'Admins only';
        }
        $lines = array_filter([
            Permissions::includes($permission),
            $locked ? null : Permissions::neededBy($permission, collect($this->data['permissions'] ?? [])->flatten()->all()),
        ]);

        return $lines === [] ? null : new HtmlString(collect($lines)->map(fn ($line) => e($line))->join('<br>'));
    }

    private function turnOnWhatIsNeeded(): void
    {
        $chosen = Permissions::complete(collect($this->data['permissions'] ?? [])->flatten()->all());
        $this->form->fill(['permissions' => collect(Permissions::details())->map(fn ($group) => array_values(array_intersect(array_keys($group), $chosen)))->all()]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('users.manage'), 403);
        $chosen = collect($this->form->getState()['permissions'] ?? [])->flatten()->all();
        $this->manager()->setPermissions(auth()->user(), $this->current(), $chosen);
        $this->select($this->role);

        Notification::make()->title('Saved')->body("Everyone in {$this->current()->name} has these permissions now.")->success()->send();
    }

    public function createAction(): Action
    {
        return Action::make('create')->label('New role')
            ->schema([
                TextInput::make('name')->required()->maxLength(40)->placeholder('Help desk'),
                Select::make('copy')->label('Start from')->placeholder('No permissions')
                    ->options(fn () => $this->manager()->roles(app(Tenancy::class)->tenant())->reject(fn (Role $r) => $r->isAdmin())->pluck('name', 'public_id')),
            ])
            ->action(function (array $data) {
                $tenant = app(Tenancy::class)->tenant();
                $role = $this->manager()->create(auth()->user(), $tenant, $data['name'], filled($data['copy'] ?? null) ? $this->manager()->find($tenant, $data['copy']) : null);
                $this->select($role->public_id);
                Notification::make()->title("{$role->name} created")->success()->send();
            });
    }

    public function renameAction(): Action
    {
        return Action::make('rename')->label('Rename')->color('gray')
            ->visible(fn () => ! $this->current()->isBuiltIn())
            ->schema([TextInput::make('name')->required()->maxLength(40)])
            ->fillForm(fn () => ['name' => $this->current()->name])
            ->action(function (array $data) {
                $this->manager()->rename(auth()->user(), $this->current(), $data['name']);
                Notification::make()->title('Renamed')->success()->send();
            });
    }

    public function resetAction(): Action
    {
        return Action::make('reset')->label('Reset to default')->color('gray')
            ->visible(fn () => $this->current()->isBuiltIn() && ! $this->current()->isAdmin())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Reset '.$this->current()->name.'?')
            ->modalDescription('Its permissions go back to what TekStacks gives every company.')
            ->modalSubmitActionLabel('Reset')
            ->action(function () {
                $this->manager()->reset(auth()->user(), $this->current());
                $this->select($this->role);
                Notification::make()->title('Reset to default')->success()->send();
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => ! $this->current()->isBuiltIn())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Delete '.$this->current()->name.'?')
            ->modalDescription('Only a role nobody is in can be deleted.')
            ->modalSubmitActionLabel('Delete')
            ->action(function () {
                $this->manager()->delete(auth()->user(), $this->current());
                $this->select(null);
                Notification::make()->title('Deleted')->success()->send();
            });
    }

    public function render(): View
    {
        return view('livewire.roles', [
            'roles' => $this->manager()->roles(app(Tenancy::class)->tenant()),
            'current' => $this->current(),
        ]);
    }
}

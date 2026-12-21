<?php

namespace App\Livewire\Configure;

use App\Catalog\Statuses;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Status;
use App\Support\RowActions;
use App\Tenancy\OrganizationScope;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The tenant's equipment statuses: names, colors, order, and which status
 * carries each role. Needs catalog.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Statuses')]
class StatusIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function fields(?Status $status = null): array
    {
        return [
            TextInput::make('name')->required()->maxLength(60)
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($status) {
                    if (Status::where('name', trim((string) $value))->whereKeyNot($status?->getKey() ?? 0)->exists()) {
                        $fail('There is already a status with that name.');
                    }
                }),
            ColorPicker::make('color')->required()->regex('/^#[0-9a-fA-F]{6}$/')->default('#6b7280'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Status::query()->withCount(['assets' => fn ($q) => $q->withoutGlobalScope(OrganizationScope::class)]))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->badge()->color(fn (Status $status) => Color::hex($status->color)),
                TextColumn::make('role')->label('Used for')
                    ->formatStateUsing(fn (?string $state) => $state ? Status::ROLES[$state] : null)->placeholder('Label only'),
                TextColumn::make('assets_count')->label('Equipment'),
                TextColumn::make('archived_at')->label('State')->badge()
                    ->state(fn (Status $status) => $status->archived_at ? 'Archived' : 'Active')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                Action::make('create')->label('Add status')
                    ->schema(self::fields())
                    ->action(function (array $data) {
                        app(Statuses::class)->save(auth()->user(), null, $data);
                        Notification::make()->title(trim($data['name']).' added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->icon('heroicon-o-pencil-square')
                    ->schema(fn (Status $status) => self::fields($status))
                    ->fillForm(fn (Status $status) => $status->only(['name', 'color']))
                    ->action(fn (Status $status, array $data) => app(Statuses::class)->save(auth()->user(), $status, $data)),
                Action::make('role')->label('Use for')->icon('heroicon-o-bolt')
                    ->modalDescription('Each of these belongs to exactly one status. Giving it to this one takes it from the one that has it now.')
                    ->schema([Select::make('role')->label('Use this status for')->required()->options(Status::ROLES)])
                    ->visible(fn (Status $status) => $status->archived_at === null)
                    ->action(function (Status $status, array $data) {
                        try {
                            app(Statuses::class)->moveRole(auth()->user(), $status, $data['role']);
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["mountedActions.0.data.{$k}" => $m])->all());
                        }
                        Notification::make()->title("{$status->name} is now used for ".mb_strtolower(Status::ROLES[$data['role']]))->success()->send();
                    }),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('It stops being offered. Equipment already in it keeps it.')
                    ->visible(fn (Status $status) => $status->archived_at === null && $status->role === null)
                    ->action(fn (Status $status) => app(Statuses::class)->archive(auth()->user(), $status)),
                Action::make('restore')->icon('heroicon-o-arrow-path')
                    ->visible(fn (Status $status) => $status->archived_at !== null)
                    ->action(fn (Status $status) => app(Statuses::class)->archive(auth()->user(), $status, false)),
            ]));
    }

    /** Dragging rows: the order goes through Statuses, by public id, instead of Filament's own update. */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if (! $this->getTable()->isReorderable()) {
            return;
        }

        $statuses = Status::whereIn('public_id', array_map('strval', $order))->get()->keyBy('public_id');
        app(Statuses::class)->reorder(auth()->user(), array_values(array_filter(array_map(fn ($id) => $statuses[$id] ?? null, $order))));
    }

    public function render(): View
    {
        return view('livewire.configure.statuses');
    }
}

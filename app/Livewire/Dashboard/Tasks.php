<?php

namespace App\Livewire\Dashboard;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Asset;
use App\Models\Task;
use App\Models\User;
use App\Support\RowActions;
use App\Tasks\Tasks as TaskWrites;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Component;

/**
 * Home page: the team's open tasks, soonest due first, mine by default. Needs tasks.manage.
 */
class Tasks extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** On the Tasks page, which has its own title, the table has no heading of its own. */
    public bool $onPage = false;

    /** Runs on every request, so a snapshot saved before the viewer lost access answers nothing. */
    public function boot(): void
    {
        abort_unless(auth()->user()->can('tasks.manage'), 403);
    }

    /**
     * The task form. The equipment page sets About itself, so it leaves the picker out.
     *
     * @return list<\Filament\Schemas\Components\Component>
     */
    public static function fields(bool $about = true): array
    {
        return [
            TextInput::make('title')->required()->maxLength(255),
            DatePicker::make('due_on')->label('Due'),
            Select::make('assigned_to_user_id')->label('For')->placeholder('Anyone')
                ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id'))->publicIds(User::class),
            ...($about ? [Select::make('about_asset_id')->label('About')->placeholder('Nothing')->searchable()
                ->options(fn (?Task $record) => self::aboutOptions($record))->publicIds(Asset::class)] : []),
            Textarea::make('notes')->rows(2),
        ];
    }

    /**
     * Equipment of the task's client (the current client for a new task) that is not disposed, plus what the task is
     * already about, by public id.
     *
     * @return array<string, string>
     */
    private static function aboutOptions(?Task $task): array
    {
        $current = $task?->subject_type === (new Asset)->getMorphClass() ? $task->subject_id : null;

        return Asset::withoutGlobalScope(OrganizationScope::class)->with('manufacturer')
            ->where('organization_id', $task?->organization_id ?? app(Tenancy::class)->organization()->getKey())
            ->where(fn (Builder $query) => $query->active()->when($current !== null, fn (Builder $query) => $query->orWhere('id', $current)))
            ->orderBy('asset_tag')->limit(1000)->get()
            ->mapWithKeys(fn (Asset $asset) => [$asset->public_id => $asset->displayName()])->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Task::query()->with(['assignee', 'subject']))
            ->heading($this->onPage ? null : new HtmlString(svg('heroicon-o-check-circle', 'h-5 w-5 text-blue-500')->toHtml().'Tasks'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('completed_at is not null')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id'))
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('title')->searchable()->wrap()
                    ->description(fn (Task $task) => $task->notes ? str($task->notes)->limit(80) : null),
                TextColumn::make('subject')->label('About')
                    ->state(fn (Task $task) => $task->subject instanceof Asset ? (trim(($task->subject->manufacturer?->name ?? '').' '.($task->subject->model ?? '')).($task->subject->asset_tag ? ' '.$task->subject->asset_tag : '')) : null)
                    ->url(fn (Task $task) => $task->subject instanceof Asset ? route('assets.show', $task->subject) : null)
                    ->placeholder(''),
                TextColumn::make('assignee.name')->label('For')->placeholder('Anyone'),
                TextColumn::make('due_on')->label('Due')->date()->placeholder('No date')
                    ->color(fn (Task $task) => $task->isOverdue() ? 'danger' : null),
                TextColumn::make('completed_at')->label('Done')->since()->placeholder('Open')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('show')->label('Show')->default('mine')->excludeWhenResolvingRecord()
                    ->options(['mine' => 'Mine and anyone\'s, open', 'open' => 'Everyone\'s, open', 'done' => 'Done'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? 'mine') {
                        'done' => $query->whereNotNull('completed_at'),
                        'open' => $query->open(),
                        default => $query->open()->where(fn ($q) => $q->whereNull('assigned_to_user_id')->orWhere('assigned_to_user_id', auth()->id())),
                    }),
            ])
            ->headerActions([
                Action::make('create')->label('Add task')
                    ->visible(fn () => ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(self::fields())
                    ->action(function (array $data) {
                        app(TaskWrites::class)->add(auth()->user(), $data);
                        Notification::make()->title('Task added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('claim')->label('Claim')->icon('heroicon-o-hand-raised')
                    ->visible(fn (Task $task) => $task->completed_at === null && $task->assigned_to_user_id === null)
                    ->action(function (Task $task) {
                        try {
                            app(TaskWrites::class)->claim(auth()->user(), $task);
                        } catch (Conflict $e) {
                            Notification::make()->title(rtrim($e->getMessage(), '.'))->warning()->send();

                            return;
                        }
                        Notification::make()->title('Task claimed')->success()->send();
                    }),
                Action::make('complete')->label('Done')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (Task $task) => $task->completed_at === null)
                    ->action(fn (Task $task) => app(TaskWrites::class)->complete(auth()->user(), $task)),
                Action::make('reopen')->label('Reopen')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn (Task $task) => $task->completed_at !== null)
                    ->action(fn (Task $task) => app(TaskWrites::class)->reopen(auth()->user(), $task)),
                Action::make('clone')->icon('heroicon-o-document-duplicate')
                    ->action(function (Task $task) {
                        $clone = app(TaskWrites::class)->clone(auth()->user(), $task);
                        Notification::make()->title('Task cloned')->success()->send();
                        $this->replaceMountedAction('edit', context: ['table' => true, 'recordKey' => $clone->public_id]);
                    }),
                Action::make('edit')->icon('heroicon-o-pencil-square')
                    ->schema(self::fields())
                    ->fillForm(fn (Task $task) => [...$task->only(['title', 'notes', 'assigned_to_user_id']), 'due_on' => $task->due_on?->toDateString(),
                        'about_asset_id' => $task->subject_type === (new Asset)->getMorphClass() ? $task->subject_id : null])
                    ->action(fn (Task $task, array $data) => app(TaskWrites::class)->save(auth()->user(), $task, $data)),
                Action::make('delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->action(fn (Task $task) => app(TaskWrites::class)->delete(auth()->user(), $task)),
            ]))
            ->emptyStateHeading('Nothing to do')
            ->emptyStateDescription('Add a task for yourself or the team, such as reimaging a laptop or ordering a replacement.');
    }

    public function render(): View
    {
        return view('livewire.dashboard.tasks');
    }
}

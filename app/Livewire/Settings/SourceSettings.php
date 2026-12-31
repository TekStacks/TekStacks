<?php

namespace App\Livewire\Settings;

use App\Features\Feature;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Imports\Source;
use App\Imports\SourceConnections;
use App\Imports\Sources;
use App\Models\Organization;
use App\Models\SourceConnection;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Carbon\CarbonInterface;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration, Sources: every source the company can bring records in from, and the named connections of those that
 * sign in somewhere, added (tied to a client, in a company that manages clients), given a client when saved without one,
 * renamed, deleted and their auto-apply turned on or off here. Credentials are typed once and never shown again. Needs sources.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Sources')]
class SourceSettings extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @var array<string, array{0: ?string, 1: int}> each connection syncing at the last render, by public id, with when it had last synced and its failures in a row */
    #[Locked]
    public array $syncing = [];

    public function mount(): void
    {
        $this->authorize('sources.manage');
    }

    /** @return array<string, Source> the sources a company adds connections to */
    private static function connecting(): array
    {
        return array_filter(app(Sources::class)->all(), fn (Source $source) => $source->needsConnection());
    }

    public function table(Table $table): Table
    {
        $connecting = self::connecting();
        $available = array_filter($connecting, fn (Source $source) => $source->onPlan(app(Tenancy::class)->tenant()));
        $offPlan = $connecting !== [] && ! app(Tenancy::class)->tenant()->hasFeature(Feature::OutsideSources);
        $notOnPlan = 'Outside sources are not on your plan. See Billing for the plans that include them.';
        $clients = app(Tenancy::class)->tenant()->managesClients();
        $fetching = SourceConnection::query()->whereIn('source', array_keys(array_filter($connecting, fn (Source $source) => $source->adapter !== null)))->exists();

        return $table
            ->query(SourceConnection::query()->with(['organization', 'tenant']))
            ->heading('Connections')
            ->description($offPlan ? "{$notOnPlan} Your connections are kept but not synced." : 'Each connection signs in to its source with its own credentials.')
            ->defaultSort('name')
            ->paginated(false)
            ->poll(fn () => SourceConnection::query()->syncing()->exists() ? '5s' : null)
            ->columns([
                // On a phone, where Source, Client and Auto-apply are hidden, they show under the name.
                TextColumn::make('name')->label('Name')->sortable()->html()->wrap()
                    ->formatStateUsing(fn (string $state, SourceConnection $connection) => new HtmlString(e($state)
                        .'<span class="block text-sm text-gray-500 md:hidden dark:text-gray-400">'.e(self::sourceName($connection->source)
                            .($clients ? ', '.($connection->organization->name ?? 'no client') : '').', auto-apply '.($connection->auto_apply ? 'on' : 'off')
                            .self::syncState($connection)).'</span>'
                        .($connection->needsClient() ? '<span class="block text-sm text-amber-700 dark:text-amber-400">Collects nothing until its client is picked.</span>' : '')
                        .(self::failure($connection) === null ? '' : '<span class="block text-sm wrap-anywhere text-red-600 md:hidden dark:text-red-400">'.e(self::failure($connection)).'</span>'))),
                TextColumn::make('source')->label('Source')->visibleFrom('md')->formatStateUsing(fn (string $state) => self::sourceName($state)),
                TextColumn::make('organization.name')->label('Client')->visible($clients)->visibleFrom('md')->placeholder('No client'),
                TextColumn::make('auto_apply')->label('Auto-apply')->badge()->visibleFrom('md')
                    ->formatStateUsing(fn (bool $state) => $state ? 'On' : 'Off')->color(fn (bool $state) => $state ? 'success' : 'gray'),
                TextColumn::make('last_synced_at')->label('Last synced')->placeholder(fn (SourceConnection $connection) => self::syncs($connection) ? 'Not synced yet' : null)->visible($fetching)->visibleFrom('md')
                    ->description(fn (SourceConnection $connection) => self::failure($connection) === null ? null : new HtmlString('<span class="wrap-anywhere">'.e(self::failure($connection)).'</span>'))->wrap()
                    ->state(fn (SourceConnection $connection) => $connection->isSyncing() ? 'Syncing now' : $connection->last_synced_at)
                    ->formatStateUsing(fn (CarbonInterface|string $state) => $state instanceof CarbonInterface ? $state->local()->format('M j, Y g:i A') : $state),
                TextColumn::make('created_at')->label('Added')->date()->visibleFrom('md'),
            ])
            ->headerActions([
                Action::make('add')->label('Add a connection')
                    ->visible($available !== [] && ! $offPlan)
                    ->modalHeading('Add a connection')->modalSubmitActionLabel('Add connection')
                    ->schema(fn () => [
                        Select::make('source')->label('Source')->required()->live()
                            ->options(array_map(fn (Source $source) => $source->name, $available)),
                        TextInput::make('name')->label('Name')->required()->maxLength(100)
                            ->helperText('Tells this connection apart from the source\'s others, such as the office or account it reads.'),
                        self::clientSelect()->visible($clients)
                            ->helperText('Its records land in this client. It cannot be changed later: add another connection for another client.'),
                        ...collect($available)->flatMap(fn (Source $source) => collect($source->credentials)->map(fn (string $label, string $key) => (isset($source->choices[$key])
                            ? Select::make("credentials.{$source->key}.{$key}")->options($source->choices[$key])
                            : TextInput::make("credentials.{$source->key}.{$key}")->password($source->isSecret($key))->autocomplete($source->isSecret($key) ? 'new-password' : null)->maxLength(4000))
                            ->label($label)->required()->helperText($source->help[$key] ?? null)
                            ->visible(fn (Get $get) => $get('source') === $source->key))->values())->all(),
                    ])
                    ->action(function (array $data, SourceConnections $connections) {
                        $connection = self::onForm(fn () => $connections->add(auth()->user(), (string) $data['source'], (string) $data['name'],
                            $data['credentials'][$data['source']] ?? [], filled($data['client'] ?? null) ? (string) $data['client'] : null),
                            fn (string $key) => in_array($key, ['name', 'source', 'client'], true) ? $key : "credentials.{$data['source']}.{$key}");
                        Notification::make()->title("{$connection->name} is added")->body('Its credentials are saved and are not shown again.')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('pickClient')->label('Pick its client')->icon('heroicon-o-building-office-2')->color('gray')
                    ->visible(fn (SourceConnection $connection) => $connection->needsClient())
                    ->modalHeading(fn (SourceConnection $connection) => "Pick the client of {$connection->name}")
                    ->modalDescription(fn (SourceConnection $connection) => 'What it collects from now on lands in this client.'
                        .self::moveNote($connection->pendingUpdates()->whereNull('organization_id')->count())
                        .' It cannot be changed later: add another connection for another client.')
                    ->modalSubmitActionLabel('Pick client')
                    ->schema([self::clientSelect()])
                    ->action(function (SourceConnection $connection, array $data, SourceConnections $connections) {
                        self::onForm(fn () => $connections->pickClient(auth()->user(), $connection, (string) $data['client']), fn (string $key) => $key);
                        Notification::make()->title("{$connection->name} belongs to {$connection->fresh()->organization->name}")->success()->send();
                        $this->dispatch('source-connection-client-picked');
                    }),
                Action::make('sync')->label('Sync now')->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn (SourceConnection $connection) => ! $offPlan && self::syncs($connection) && app(Sources::class)->get($connection->source)->onPlan(app(Tenancy::class)->tenant()))
                    ->action(function (SourceConnection $connection, SourceConnections $connections) {
                        try {
                            $connections->syncNow(auth()->user(), $connection);
                        } catch (ValidationException $e) {
                            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }
                        $this->syncing[$connection->public_id] = self::syncMark($connection);
                        Notification::make()->title("{$connection->name} is syncing")
                            ->body($connection->auto_apply ? 'What it fetches is applied as it arrives.' : 'What it fetches waits on Incoming updates.')->success()->send();
                    }),
                Action::make('auto_apply')->color('gray')
                    ->label(fn (SourceConnection $connection) => $connection->auto_apply ? 'Turn off auto-apply' : 'Turn on auto-apply')
                    ->icon(fn (SourceConnection $connection) => $connection->auto_apply ? 'heroicon-o-bolt-slash' : 'heroicon-o-bolt')
                    ->requiresConfirmation()
                    ->modalHeading(fn (SourceConnection $connection) => ($connection->auto_apply ? 'Turn off auto-apply for ' : 'Turn on auto-apply for ').$connection->name.'?')
                    ->modalDescription(fn (SourceConnection $connection) => $connection->auto_apply
                        ? 'What it sends waits on Incoming updates for someone to apply or reject.'
                        : 'What it sends is applied as it arrives, with no one reviewing it first. Applied updates stay listed on Incoming updates, and the activity log names the source.')
                    ->modalSubmitActionLabel(fn (SourceConnection $connection) => $connection->auto_apply ? 'Turn off' : 'Turn on')
                    ->action(function (SourceConnection $connection, SourceConnections $connections) {
                        $connections->autoApply(auth()->user(), $connection, $on = ! $connection->auto_apply);
                        Notification::make()->title('Auto-apply is '.($on ? 'on' : 'off')." for {$connection->name}")->success()->send();
                    }),
                Action::make('rename')->label('Rename')->icon('heroicon-o-pencil-square')->color('gray')->modalSubmitActionLabel('Rename')
                    ->schema([TextInput::make('name')->label('Name')->required()->maxLength(100)])
                    ->fillForm(fn (SourceConnection $connection) => ['name' => $connection->name])
                    ->action(function (SourceConnection $connection, array $data, SourceConnections $connections) {
                        self::onForm(fn () => $connections->rename(auth()->user(), $connection, (string) $data['name']), fn (string $key) => $key);
                        Notification::make()->title('Renamed')->success()->send();
                    }),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (SourceConnection $connection) => "Delete {$connection->name}?")
                    ->modalDescription(fn (SourceConnection $connection) => self::deleteWarning($connection->pendingUpdates()->count()))
                    ->modalSubmitActionLabel('Delete')
                    ->action(function (SourceConnection $connection, SourceConnections $connections) {
                        $connections->delete(auth()->user(), $connection);
                        Notification::make()->title("{$connection->name} is deleted")->success()->send();
                        $this->dispatch('source-connection-deleted');
                    }),
            ]))
            ->emptyStateHeading('No connections')
            ->emptyStateDescription(match (true) {
                $connecting === [] => 'None of the sources here needs one.',
                $offPlan => $notOnPlan,
                $available === [] => 'None of the sources on your plan needs one.',
                default => 'Add one for each account a source reads.',
            });
    }

    /** The company's clients to pick a connection's from, by public id. */
    private static function clientSelect(): Select
    {
        return Select::make('client')->label('Client')->required()
            ->options(fn () => Organization::query()->orderBy('name')->pluck('name', 'public_id')->all());
    }

    /** What picking a connection's client does with the updates it left waiting without one. */
    private static function moveNote(int $waiting): string
    {
        return match ($waiting) {
            0 => '',
            1 => ' 1 waiting update moves there to be reviewed; nothing is applied.',
            default => " {$waiting} waiting updates move there to be reviewed; nothing is applied.",
        };
    }

    /** What deleting a connection takes with it, by how many of the updates it sent are waiting. */
    private static function deleteWarning(int $waiting): string
    {
        $dropped = match ($waiting) {
            0 => '',
            1 => ', and the update it sent that is waiting is dropped',
            default => ", and the {$waiting} updates it sent that are waiting are dropped",
        };

        return "Its credentials are erased from TekStacks{$dropped}. Records it brought in stay as they are.";
    }

    /** When the connection last synced, or that it is syncing, as the phone line under its name says it. */
    private static function syncState(SourceConnection $connection): string
    {
        return match (true) {
            ! self::syncs($connection) => '',
            $connection->isSyncing() => ', syncing now',
            $connection->last_synced_at === null => ', not synced yet',
            default => ', synced '.$connection->last_synced_at->diffForHumans(),
        };
    }

    /** Why the connection's last sync failed, as the page says it, or null when it did not. */
    private static function failure(SourceConnection $connection): ?string
    {
        return $connection->last_error === null ? null : "Last sync failed: {$connection->last_error}";
    }

    /** Whether the connection's source fetches from its provider, so it can be synced from here. */
    private static function syncs(SourceConnection $connection): bool
    {
        return (app(Sources::class)->all()[$connection->source] ?? null)?->adapter !== null;
    }

    /** The name of the source a connection is for, or its key when no source has it any longer. */
    private static function sourceName(string $key): string
    {
        return app(Sources::class)->all()[$key]->name ?? $key;
    }

    /**
     * Runs a write and puts what it refuses on the open form's fields.
     *
     * @template T
     *
     * @param  \Closure(): T  $run
     * @param  \Closure(string): string  $field  the form field for a refused key
     * @return T
     */
    private static function onForm(\Closure $run, \Closure $field): mixed
    {
        try {
            return $run();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, string $key) => ['mountedActions.0.data.'.$field($key) => $m])->all());
        }
    }

    /**
     * What a screen reader hears about syncs: each one running, and each that ended since the last render, finished,
     * failed with its reason or stopped, so the live region announces it as it changes.
     *
     * @return list<string>
     */
    private function syncAnnouncements(): array
    {
        $previous = $this->syncing;
        $running = SourceConnection::query()->syncing()->get()->keyBy('public_id');
        $ended = SourceConnection::query()->whereIn('public_id', array_keys(array_diff_key($previous, $running->all())))->get();
        $this->syncing = $running->map(fn (SourceConnection $connection) => $previous[$connection->public_id] ?? self::syncMark($connection))->all();

        return [
            ...$running->map(fn (SourceConnection $connection) => "Syncing {$connection->name}")->values()->all(),
            ...$ended->map(function (SourceConnection $connection) use ($previous) {
                [$synced, $failures] = $previous[$connection->public_id];

                return match (true) {
                    $connection->last_synced_at?->toIso8601String() !== $synced => "{$connection->name} finished syncing",
                    $connection->sync_failures > $failures => "{$connection->name} failed to sync: {$connection->last_error}",
                    default => "{$connection->name} stopped syncing before it finished",
                };
            })->all(),
        ];
    }

    /**
     * When the connection last synced and how many syncs in a row have failed, which tell how a sync of it ended.
     *
     * @return array{0: ?string, 1: int}
     */
    private static function syncMark(SourceConnection $connection): array
    {
        return [$connection->last_synced_at?->toIso8601String(), $connection->sync_failures];
    }

    public function render(): View
    {
        $counts = SourceConnection::query()->toBase()->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source');

        return view('livewire.settings.sources', ['sources' => app(Sources::class)->all(), 'tenant' => app(Tenancy::class)->tenant(), 'counts' => $counts, 'announcements' => $this->syncAnnouncements()]);
    }
}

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
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration, Sources: every source the company can bring records in from, and the named connections of those that
 * sign in somewhere, added (tied to a client, in a company that manages clients), renamed, deleted and their auto-apply
 * turned on or off here. Credentials are typed once and never shown again. Needs sources.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Sources')]
class SourceSettings extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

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
        $offPlan = $connecting !== [] && ! app(Tenancy::class)->tenant()->hasFeature(Feature::OutsideSources);
        $notOnPlan = 'Outside sources are not on your plan. See Billing for the plans that include them.';
        $clients = app(Tenancy::class)->tenant()->managesClients();

        return $table
            ->query(SourceConnection::query()->with('organization'))
            ->heading('Connections')
            ->description($offPlan ? $notOnPlan : 'Each connection signs in to its source with its own credentials.')
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                // On a phone, where Source, Client and Auto-apply are hidden, they show under the name.
                TextColumn::make('name')->label('Name')->sortable()->html()->wrap()
                    ->formatStateUsing(fn (string $state, SourceConnection $connection) => new HtmlString(e($state)
                        .'<span class="block text-sm text-gray-500 md:hidden dark:text-gray-400">'.e(self::sourceName($connection->source)
                            .($clients ? ', '.($connection->organization->name ?? 'no client') : '').', auto-apply '.($connection->auto_apply ? 'on' : 'off')).'</span>')),
                TextColumn::make('source')->label('Source')->visibleFrom('md')->formatStateUsing(fn (string $state) => self::sourceName($state)),
                TextColumn::make('organization.name')->label('Client')->visible($clients)->visibleFrom('md')->placeholder('Picked on each update'),
                TextColumn::make('auto_apply')->label('Auto-apply')->badge()->visibleFrom('md')
                    ->formatStateUsing(fn (bool $state) => $state ? 'On' : 'Off')->color(fn (bool $state) => $state ? 'success' : 'gray'),
                TextColumn::make('created_at')->label('Added')->date()->visibleFrom('md'),
            ])
            ->headerActions([
                Action::make('add')->label('Add a connection')
                    ->visible($connecting !== [] && ! $offPlan)
                    ->modalHeading('Add a connection')->modalSubmitActionLabel('Add connection')
                    ->schema(fn () => [
                        Select::make('source')->label('Source')->required()->live()
                            ->options(array_map(fn (Source $source) => $source->name, $connecting)),
                        TextInput::make('name')->label('Name')->required()->maxLength(100)
                            ->helperText('Tells this connection apart from the source\'s others, such as the office or account it reads.'),
                        Select::make('client')->label('Client')->visible($clients)->placeholder('Pick on each update')
                            ->options(fn () => Organization::query()->orderBy('name')->pluck('name', 'public_id')->all())
                            ->helperText('Its records land in this client. With none, you pick the client on each new record before applying it, under All clients on Incoming updates.'),
                        ...collect($connecting)->flatMap(fn (Source $source) => collect($source->credentials)->map(fn (string $label, string $key) => TextInput::make("credentials.{$source->key}.{$key}")
                            ->label($label)->password($source->isSecret($key))->autocomplete($source->isSecret($key) ? 'new-password' : null)->required()->maxLength(4000)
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
                default => 'Add one for each account a source reads.',
            });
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

    public function render(): View
    {
        $counts = SourceConnection::query()->toBase()->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source');

        return view('livewire.settings.sources', ['sources' => app(Sources::class)->all(), 'counts' => $counts]);
    }
}

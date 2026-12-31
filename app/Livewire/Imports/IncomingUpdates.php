<?php

namespace App\Livewire\Imports;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Imports\ApplyIncomingUpdate;
use App\Imports\CsvTemplate;
use App\Imports\EmployeeCells;
use App\Imports\ImportMappings;
use App\Imports\ImportSpreadsheet;
use App\Imports\IncomingDigest;
use App\Imports\PresetMappings;
use App\Imports\RecordTypes;
use App\Imports\Sources;
use App\Imports\SpreadsheetRows;
use App\Imports\UndoBatch;
use App\Models\ImportBatch;
use App\Models\ImportMapping;
use App\Models\IncomingUpdate;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Incoming updates waiting for review, from every source: each new record or changed fields, old beside new, or a
 * record missing from a full sync since it ran (a person, or a service), applied or rejected one at a time, a selection
 * at once, or every waiting update of the batch filtered on. Applying a record missing from a sync asks to confirm, and
 * a bulk apply says how many people it marks as left and how many of each other type it ends. One refused in a bulk
 * apply stays listed as failed with its reason. Filters narrow the list by source, record type, kind, batch and state;
 * those applied, by a person or automatically by their source, are listed under the state filter. Needs
 * incoming.review, and lists only the record types the person may see. Uploading a CSV of locations, equipment,
 * employees, device models, software, licenses, license seats, services, clusters, links, accessories, VLANs, subnets,
 * IP addresses, racks, circuits, cables, virtual machines, vendors or the company's lists needs imports.run and takes
 * two steps: the file, with the record type (the one a link names, which opens the import on arrival, else locations)
 * and optionally the one field rows are matched on, then the field each of its columns goes to, guessed from its header
 * or taken from a saved mapping of that type or a ready-made one for another tool's export. It then runs as a queued
 * import. Each import the person started shows above the list, its progress, then its counts or failure, until it is
 * dismissed or a day has passed since it ended. Download CSV, with imports.run, gives a CSV to fill in for a record
 * type, with or without sample rows. Each import in the client whose rows wait for review is listed, with imports.run,
 * with a link to review it. With a batch filtered under Applied, Undo batch proposes the updates that reverse it and
 * lists them waiting, with the records it kept and why above them. Applying one that deletes a record asks first,
 * naming it.
 */
#[Layout('layouts::tenant')]
#[Title('Incoming updates')]
class IncomingUpdates extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** The record types a spreadsheet imports here, by their plural name. */
    private const IMPORTS = ['locations' => 'Locations', 'assets' => 'Equipment', 'employees' => 'Employees', 'device_models' => 'Device models',
        'software' => 'Software', 'licenses' => 'Licenses', 'license_seats' => 'License seats', 'services' => 'Services', 'clusters' => 'Clusters', 'links' => 'Links', 'accessories' => 'Accessories', 'vlans' => 'VLANs',
        'subnets' => 'Subnets', 'ip_addresses' => 'IP addresses', 'racks' => 'Racks', 'circuits' => 'Circuits', 'connections' => 'Cables', 'virtual_machines' => 'Virtual machines',
        'vendors' => 'Vendors', 'asset_types' => 'Types', 'manufacturers' => 'Makes', 'asset_statuses' => 'Statuses', 'departments' => 'Departments'];

    /** Each kind of incoming update as the list labels it. */
    private const KINDS = ['new' => 'New', 'changed' => 'Changed', IncomingUpdate::STATUS => 'Missing', 'undo' => 'Undo', 'delete' => 'Delete'];

    /** What a file of each record type must know beyond its column names. */
    private const COLUMN_NOTES = ['assets' => 'Assigned to is the employee\'s email. New equipment needs a Type.',
        'employees' => 'A location or department not on its list yet is added when you complete the import. A file without emails: set Match rows on to Name.',
        'device_models' => 'Each row needs a Make, Model and Type. A model already in the device library waits under Needs fixing as already listed.',
        'licenses' => 'A row matches the license of its Software with its Name, or the one with no name when the row gives none. New licenses go to employees unless Seats go to says otherwise. Software or a vendor not on its list yet is added when you complete the import. A key is stored encrypted and shown as Hidden.',
        'license_seats' => 'A row names its license by Software, and by License too when the software has several. Held by is the employee\'s email, or for a per machine license the equipment\'s serial number or asset tag, or a virtual machine\'s name. A seat already given is left as it is. Licenses and who holds them are never proposed: add or import them first.',
        'services' => 'New services need a Kind. A vendor not on the list yet is added when you complete the import.',
        'clusters' => 'New clusters need a Platform. A location not on its list yet is added when you complete the import.',
        'links' => 'New links need an Address. Passwords are never imported: keep them in the Vault.',
        'vlans' => 'A number is used once per location, so a row matches the VLAN with its number at its Location. A row with no Location matches the only VLAN with its number, or the one at every location when several have it, and keeps its locations. New VLANs need a Name. A location not on its list yet is added when you complete the import.',
        'subnets' => 'A network is used once per location, so a row matches the subnet with its network at its Location. A row with no Location matches the only subnet with its network, or the one at every location when several have it. A subnet on a VLAN is at its VLAN\'s locations and stays on its VLAN. New subnets need a Name. A location not on its list yet is added when you complete the import.',
        'ip_addresses' => 'An address is used once per subnet, so a row matches the address in the smallest subnet that holds it, narrowed by Subnet (its network, such as 10.0.5.0/24) and Location when the row gives them. When several subnets could hold a new address, as with one network at two locations, give its Location. Subnets are never proposed: add or import them first. New addresses are Static unless Kind says otherwise.',
        'racks' => 'A name is used once per location, so a row matches the rack with its name at its Location. A row with no Location matches the only rack with its name, or the one at no location when several have it. New racks are 42U, 4-post open frame, numbered from the bottom, unless the file says otherwise. A location not on its list yet is added when you complete the import.',
        'circuits' => 'New circuits need a Type and a Provider. A Point to point or Dark fiber circuit with Owned set to Yes has no Provider. Internet needs its location as From location, MPLS, VPLS / Metro Ethernet and Other a From location, and Point to point and Dark fiber both a From and a To location. MPLS and VPLS / Metro Ethernet take a Private network of their type, or a To location, not both. Private networks are never proposed: add them first. None takes a circuit off its private network. Internet service is Dedicated or Broadband. A provider or location not on its list yet is added when you complete the import.',
        'connections' => 'A row names the equipment at each end by serial number, asset tag or a name no other equipment has, with its port. A cable already recorded between the same ports, either way round, is left as it is. Equipment is never proposed: add or import it first.',
        'virtual_machines' => 'New virtual machines need a Cluster already recorded: add or import clusters first. A vendor not on the list yet, for a virtual appliance, is added when you complete the import.'];

    /** The links note for a company that manages clients, where a new link belongs to the client in view. */
    private const LINKS_FOR_CLIENTS = 'New links need an Address, and belong to the client you are in. Passwords are never imported: keep them in the Vault.';

    /** The value of a column the person chose to leave out of the import. */
    private const SKIP = 'skip';

    /** The session key holding the public ids of the imports this person dismissed. */
    private const DISMISSED = 'incoming-updates.dismissed-imports';

    /** Shows again an import this person dismissed, named by its public id, as completing it begins a new stage. */
    public static function undismiss(string $batch): void
    {
        session()->put(self::DISMISSED, array_values(array_diff(session(self::DISMISSED, []), [$batch])));
    }

    /** Hides one finished or failed import, named by its public id, and moves focus to the list. */
    public function dismissImportAction(): Action
    {
        return Action::make('dismissImport')->label('Dismiss')->color('gray')->size('sm')
            ->action(function (array $arguments) {
                session()->put(self::DISMISSED, array_slice([...session(self::DISMISSED, []), (string) ($arguments['batch'] ?? '')], -50));
                $this->dispatch('incoming-update-resolved');
            });
    }

    /**
     * The spreadsheet imports the signed in person started, in the client in view.
     *
     * @return Builder<ImportBatch>
     */
    private static function ownImports(): Builder
    {
        return ImportBatch::query()->where('source', 'spreadsheet')->where('started_by_user_id', auth()->id());
    }

    /** @var list<string> the public ids of the person's imports still queued or running at the last render */
    #[Locked]
    public array $runningImports = [];

    /** The record type the import opens on, as a link from a record type's own page names it. */
    #[Url(as: 'records')]
    public ?string $importRecords = null;

    /** Names this page to Filament's opening of a default action, so a link naming a record type opens the import. */
    private const URL_IDENTIFIER = 'incoming-updates';

    /** Opens the import when a link names a record type the person may import. */
    public function mount(): void
    {
        if ($this->linkedRecords() !== null) {
            $this->defaultTableAction = 'import';
            $this->defaultActionComponent = self::URL_IDENTIFIER;
        }
    }

    public function getDefaultActionUrlIdentifier(): ?string
    {
        return self::URL_IDENTIFIER;
    }

    /** The record type a link names, when the person may import it, else null. */
    private function linkedRecords(): ?string
    {
        return array_key_exists((string) $this->importRecords, self::importable()) ? $this->importRecords : null;
    }

    /** @return array<string, string> the record types the signed in person may import here, by their plural name */
    private static function importable(): array
    {
        return array_intersect_key(self::IMPORTS, array_flip(RecordTypes::viewableBy(auth()->user())));
    }

    /** The CSV waiting for its columns to be mapped. */
    #[Locked]
    public ?TemporaryUploadedFile $upload = null;

    /** The record type of the CSV waiting for its columns to be mapped. */
    #[Locked]
    public string $recordType = 'locations';

    /** The one field its rows are matched on, or null for the record type's keys. */
    #[Locked]
    public ?string $matchOn = null;

    /** @var list<int> the positions of the columns the mapping step's tab opened with */
    #[Locked]
    public array $inView = [];

    public function table(Table $table): Table
    {
        $reviewable = fn (IncomingUpdate $update) => in_array($update->state, IncomingUpdate::OPEN, true);
        $applied = fn () => ($this->getTableFilterState('state')['value'] ?? null) === IncomingUpdate::APPLIED;
        $failed = fn () => ($this->getTableFilterState('state')['value'] ?? null) === IncomingUpdate::FAILED;
        // Applying an undo needs imports.run as well.
        $applicable = fn (IncomingUpdate $update) => $reviewable($update) && (! in_array($update->kind, ['undo', 'delete'], true) || auth()->user()->can('imports.run'));

        return $table
            ->query(IncomingUpdate::query()->whereIn('state', [...IncomingUpdate::OPEN, IncomingUpdate::APPLIED])->whereIn('record_type', RecordTypes::viewableBy(auth()->user()))->with(['resolvedBy', 'resolvedByToken']))
            ->defaultSort(fn () => $applied() ? 'resolved_at' : 'created_at', fn () => $applied() ? 'desc' : 'asc')
            ->columns([
                TextColumn::make('source')->label('Source')->formatStateUsing(fn (string $state) => app(Sources::class)->get($state)->name)->visibleFrom('md'),
                TextColumn::make('record_type')->label('Record')->formatStateUsing(fn (string $state) => RecordTypes::get($state)['label'])->wrap()
                    ->description(fn (IncomingUpdate $update) => self::recordDescription($update)),
                TextColumn::make('kind')->label('Kind')->badge()->visibleFrom('md')
                    ->formatStateUsing(fn (string $state) => self::KINDS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'new' => 'success',
                        'undo', IncomingUpdate::STATUS => 'warning',
                        'delete' => 'danger',
                        default => 'info',
                    }),
                ViewColumn::make('values')->label('Fields')->view('livewire.imports.incoming-update-values'),
                TextColumn::make('state')->label('State')->badge()->visibleFrom('md')
                    ->formatStateUsing(fn (string $state) => self::STATES[$state] ?? 'Waiting')
                    ->color(fn (string $state) => match ($state) {
                        IncomingUpdate::APPLIED => 'success',
                        IncomingUpdate::FAILED => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (IncomingUpdate $update) => self::resolvedBy($update)),
                TextColumn::make('created_at')->label('Received')->since()->toggleable()->visibleFrom('md'),
            ])
            // Every arrival starts on what is waiting, whatever was viewed before.
            ->persistFiltersInSession(false)
            ->filters([
                // Waiting lists the failed updates too, as they still wait for someone.
                SelectFilter::make('state')->label('State')->selectablePlaceholder(false)->default(IncomingUpdate::PENDING)
                    ->options(self::STATES)
                    ->query(fn (Builder $query, array $data) => in_array($data['value'] ?? null, [IncomingUpdate::FAILED, IncomingUpdate::APPLIED], true)
                        ? $query->where('state', $data['value']) : $query->whereIn('state', IncomingUpdate::OPEN)),
                SelectFilter::make('source')->label('Source')
                    ->options(fn () => array_map(fn ($source) => $source->name, app(Sources::class)->all())),
                SelectFilter::make('record_type')->label('Record')
                    ->options(fn () => collect(RecordTypes::viewableBy(auth()->user()))->mapWithKeys(fn (string $type) => [$type => RecordTypes::get($type)['label']])->sort()->all()),
                SelectFilter::make('kind')->label('Kind')->options(self::KINDS),
                SelectFilter::make('batch')->label('Batch')->searchable()
                    ->options(fn () => $this->batchOptions())->publicIds(ImportBatch::class, 'import_batch_id'),
            ])
            ->headerActions([
                Action::make('import')->label('Import a spreadsheet')
                    ->visible(fn () => auth()->user()->can('imports.run'))
                    ->modalDescription('A CSV with a header row. Next you match each column to a field or custom field, guessed from its header, or choose a saved mapping. A row that matches a record proposes the fields that differ; any other row proposes a new record. The file is read in the background, and nothing changes until you review its rows and complete the import.')
                    ->schema([
                        Select::make('record_type')->label('Records')->required()->live()
                            ->default(fn () => $this->linkedRecords() ?? 'locations')
                            ->options(fn () => self::importable())
                            ->helperText(fn (Get $get) => self::columnsHint((string) $get('record_type')))
                            ->afterStateUpdated(fn (Set $set) => $set('match_on', null)),
                        Select::make('match_on')->label('Match rows on')
                            ->placeholder(fn (Get $get) => self::keysLabel((string) $get('record_type')))
                            ->options(fn (Get $get) => self::matchOptions((string) $get('record_type')))
                            ->disabled(fn (Get $get) => self::matchOptions((string) $get('record_type')) === [])
                            ->helperText('A row matching nothing is proposed as new.'),
                        FileUpload::make('file')->label('CSV file')->required()->storeFiles(false)
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(10240),
                    ])
                    ->action(function (array $data) {
                        /** @var TemporaryUploadedFile $file */
                        $file = $data['file'];
                        if ($refusal = SpreadsheetRows::refusal($file->getRealPath(), $data['record_type'])) {
                            Notification::make()->title($refusal)->danger()->send();

                            return;
                        }
                        $this->upload = $file;
                        $this->recordType = $data['record_type'];
                        $this->matchOn = filled($data['match_on'] ?? null) ? $data['match_on'] : null;
                        $this->replaceMountedAction('map');
                    }),
                Action::make('downloadTemplate')->label('Download CSV')->color('gray')
                    ->visible(fn () => auth()->user()->can('imports.run'))
                    ->modalHeading('Download a CSV to fill in')
                    ->modalDescription('A column for each field of the records you pick, custom fields included, so an import maps every column without correction. Sample rows show what each column takes; an import skips any sample row left exactly as it is.')
                    ->modalSubmitActionLabel('Download')
                    ->schema([
                        Select::make('record_type')->label('Records')->required()
                            ->default(fn () => $this->linkedRecords() ?? 'locations')
                            ->options(fn () => self::importable()),
                        Checkbox::make('samples')->label('Include sample data'),
                    ])
                    ->action(fn (array $data) => self::template((string) $data['record_type'], (bool) ($data['samples'] ?? false))),
                Action::make('applyBatch')->label('Apply batch')->color('gray')
                    ->visible(fn () => ! $applied() && $this->batchUpdates()->isNotEmpty()
                        && ($this->filteredBatch()?->undoes_import_batch_id === null || auth()->user()->can('imports.run')))
                    ->requiresConfirmation()
                    ->modalHeading(fn () => 'Apply the '.self::waitingUpdates($this->batchUpdates()->count()).' of this batch?')
                    ->modalDescription(fn () => self::applyDescription($this->batchUpdates()))
                    ->modalSubmitActionLabel('Apply')
                    ->modalSubmitAction(fn ($action) => self::submitApply($action, $this->batchUpdates()))
                    ->action(fn () => $this->applied(app(ApplyIncomingUpdate::class)->applyMany(auth()->user(), $this->batchUpdates()))),
                Action::make('rejectBatch')->label('Reject batch')->color('danger')->outlined()
                    ->visible(fn () => ! $applied() && $this->batchUpdates()->isNotEmpty())
                    ->requiresConfirmation()
                    ->modalHeading(fn () => 'Reject the '.self::waitingUpdates($this->batchUpdates()->count()).' of this batch?')
                    ->modalDescription(fn () => self::rejectDescription($this->batchUpdates()))
                    ->modalSubmitActionLabel('Reject')
                    ->action(fn () => $this->rejected(app(ApplyIncomingUpdate::class)->rejectMany(auth()->user(), $this->batchUpdates()))),
                Action::make('undoBatch')->label('Undo batch')->color('gray')
                    ->visible(fn () => $applied() && auth()->user()->can('imports.run') && ($batch = $this->filteredBatch()) !== null && $batch->undoes_import_batch_id === null)
                    ->requiresConfirmation()
                    ->modalHeading('Undo this batch?')
                    ->modalDescription('Proposes updates that put back the values this batch changed and delete the records it added. Nothing changes until you apply them. A record edited since the import, or that other records use, is kept and listed.')
                    ->modalSubmitActionLabel('Undo')
                    ->action(fn () => $this->undo()),
            ])
            ->recordActions(RowActions::icons([
                Action::make('apply')->label('Apply')->icon('heroicon-o-check')->color(fn (?IncomingUpdate $record) => $record?->kind === 'delete' ? 'danger' : 'gray')
                    ->visible($applicable)
                    // One deleting a record, or ending one a source no longer sends, asks to confirm; any other applies at once.
                    ->requiresConfirmation(fn (?IncomingUpdate $record) => in_array($record?->kind, ['delete', IncomingUpdate::STATUS], true))
                    ->modalHeading(fn (IncomingUpdate $update) => match (true) {
                        $update->kind === 'delete' => 'Delete the '.RecordTypes::noun($update->record_type).(($name = self::recordName($update)) === null ? '' : " {$name}").'?',
                        $update->kind === IncomingUpdate::STATUS && $update->record_type === 'employees' => 'Mark '.($update->record()?->name ?? 'this employee').' as left?',
                        $update->kind === IncomingUpdate::STATUS => self::endHeading($update),
                        default => null,
                    })->modalSubmitActionLabel('Apply')
                    ->modalDescription(fn (IncomingUpdate $update) => match (true) {
                        $update->kind === 'delete' => 'It is removed for good, as if it had never been imported.',
                        $update->kind === IncomingUpdate::STATUS && $update->record_type === 'employees' => app(Sources::class)->get($update->source)->name
                            .' no longer sends them. They are marked as left, and offboarding starts if your company runs it automatically.',
                        $update->kind === IncomingUpdate::STATUS => app(Sources::class)->get($update->source)->name
                            .' no longer sends it. It is marked as '.$update->endsAs().'.',
                        default => null,
                    })
                    ->action(function (IncomingUpdate $update) {
                        try {
                            app(ApplyIncomingUpdate::class)->apply(auth()->user(), $update);
                        } catch (ValidationException|AuthorizationException|Conflict $e) {
                            Notification::make()->title($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Applied')->success()->send();
                        $this->dispatch('incoming-update-resolved');
                    }),
                Action::make('reject')->label('Reject')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible($reviewable)
                    ->requiresConfirmation()->modalHeading('Reject this update?')
                    ->modalDescription(fn (IncomingUpdate $update) => match (true) {
                        $update->kind === IncomingUpdate::STATUS && $update->record_type === 'employees' => 'Nothing is written to them, and the update leaves this list. This source does not propose them as left again unless it sends them again and they then go missing.',
                        $update->kind === IncomingUpdate::STATUS => 'Nothing is written to it, and the update leaves this list. This source does not propose it as '.$update->endsAs().' again unless it sends it again and it then goes missing.',
                        default => self::rejectDescription(new Collection([$update])),
                    })
                    ->action(function (IncomingUpdate $update) {
                        app(ApplyIncomingUpdate::class)->reject(auth()->user(), $update);
                        Notification::make()->title('Rejected')->success()->send();
                        $this->dispatch('incoming-update-resolved');
                    }),
            ]))
            // Only a row its icons act on can be selected, so a confirmation counts only what the action changes.
            ->checkIfRecordIsSelectableUsing($reviewable)
            ->toolbarActions([
                BulkAction::make('applySelected')->label('Apply')->icon('heroicon-o-check')->color('gray')
                    ->visible(fn () => ! $applied())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Collection $records) => 'Apply '.self::count($records->count(), 'update').'?')
                    ->modalDescription(fn (Collection $records) => self::applyDescription($records))
                    ->modalSubmitActionLabel('Apply')
                    ->modalSubmitAction(fn ($action, Collection $records) => self::submitApply($action, $records))
                    ->action(fn (Collection $records) => $this->applied(app(ApplyIncomingUpdate::class)->applyMany(auth()->user(), $records)))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('rejectSelected')->label('Reject')->icon('heroicon-o-x-mark')->color('danger')->outlined()
                    ->visible(fn () => ! $applied())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Collection $records) => 'Reject '.self::count($records->count(), 'update').'?')
                    ->modalDescription(fn (Collection $records) => self::rejectDescription($records))
                    ->modalSubmitActionLabel('Reject')
                    ->action(fn (Collection $records) => $this->rejected(app(ApplyIncomingUpdate::class)->rejectMany(auth()->user(), $records)))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading(fn () => $this->narrowed() ? 'Nothing matches these filters' : ($applied() ? 'Nothing applied' : ($failed() ? 'Nothing failed' : 'Nothing waiting')))
            ->emptyStateDescription(fn () => match (true) {
                $this->narrowed() => 'Clear a filter, or pick another state, to see more.',
                $applied() => 'Updates applied by a person, or automatically by their source, are listed here.',
                $failed() => 'An update that cannot be applied in a bulk apply is listed here with its reason.',
                default => 'Updates from a connected source, and those that undo a batch, show here to apply or reject. Rows of an imported spreadsheet are reviewed on the import\'s own page, under Imports to review.',
            });
    }

    /**
     * Proposes the updates that undo the batch filtered on and lists them, waiting, saying how many records it keeps.
     */
    private function undo(): void
    {
        $batch = $this->filteredBatch();
        if ($batch === null) {
            return;
        }
        try {
            $undo = app(UndoBatch::class)(auth()->user(), $batch);
        } catch (AuthorizationException|Conflict $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        $this->tableFilters['state']['value'] = IncomingUpdate::PENDING;
        $this->tableFilters['batch']['value'] = $undo->public_id;
        $this->resetPage();
        $waiting = $undo->updates()->count();
        $kept = count($undo->kept ?? []);
        $keptText = $kept === 0 ? '' : self::count($kept, 'record').' '.($kept === 1 ? 'is' : 'are').' kept, listed above';
        Notification::make()->title($waiting === 0 ? 'Nothing to undo' : 'Undo proposed')
            ->body($waiting === 0 ? "{$keptText} with why." : trim(self::count($waiting, 'update').' '.($waiting === 1 ? 'waits' : 'wait').' for review below.'.($kept === 0 ? '' : " {$keptText} them.")))
            ->success()->send();
        $this->dispatch('incoming-update-resolved');
    }

    /** The states the list is filtered on, by label. */
    private const STATES = [IncomingUpdate::PENDING => 'Waiting', IncomingUpdate::FAILED => 'Failed', IncomingUpdate::APPLIED => 'Applied'];

    /** Whether a filter other than the state narrows the list. */
    private function narrowed(): bool
    {
        return collect(['source', 'record_type', 'kind', 'batch'])->contains(fn (string $filter) => filled($this->getTableFilterState($filter)['value'] ?? null));
    }

    /**
     * @return array<string, string> the batches of record types the person may see with updates in view still waiting or
     *                               applied, so an applied batch is picked with the Applied state at once, and the one
     *                               filtered on, newest first, by public id; an undo is named by the batch it undoes
     */
    private function batchOptions(): array
    {
        $sources = app(Sources::class);
        $filtered = $this->getTableFilterState('batch')['value'] ?? null;
        $states = [...IncomingUpdate::OPEN, IncomingUpdate::APPLIED];

        $label = fn (ImportBatch $batch) => ($sources->all()[$batch->source]->name ?? $batch->source).', '
            .RecordTypes::noun($batch->record_type, plural: true).', '.$batch->created_at->local()->format('M j, g:i A');

        return ImportBatch::query()->with('undoes')->whereIn('record_type', RecordTypes::viewableBy(auth()->user()))
            ->where(fn (Builder $query) => $query->whereHas('updates', fn (Builder $query) => $query->whereIn('state', $states))
                ->when(filled($filtered), fn (Builder $query) => $query->orWhere('public_id', $filtered)))
            ->latest('id')->limit(100)->get()
            ->mapWithKeys(fn (ImportBatch $batch) => [$batch->public_id => $batch->undoes === null ? $label($batch) : 'Undo of '.$label($batch->undoes)])->all();
    }

    /** The batch the list is filtered on, else null. */
    private function filteredBatch(): ?ImportBatch
    {
        $batch = $this->getTableFilterState('batch')['value'] ?? null;

        return filled($batch) ? ImportBatch::query()->where('public_id', $batch)->first() : null;
    }

    /**
     * The updates of the batch filtered on that still wait, of the record types the person may see, in the client in
     * view.
     *
     * @return Collection<int, IncomingUpdate>
     */
    private function batchUpdates(): Collection
    {
        $batch = $this->filteredBatch();
        if ($batch === null) {
            return new Collection;
        }

        return IncomingUpdate::query()->where('import_batch_id', $batch->getKey())->whereIn('state', IncomingUpdate::OPEN)
            ->whereIn('record_type', RecordTypes::viewableBy(auth()->user()))
            ->orderBy('id')->get();
    }

    /**
     * The submit button of an apply confirmation, danger colored when it deletes a record.
     *
     * @param  Collection<int, IncomingUpdate>  $updates
     */
    private static function submitApply(mixed $submit, Collection $updates): mixed
    {
        return $updates->contains('kind', 'delete') ? $submit->color('danger') : null;
    }

    /**
     * What an apply confirmation says it does, how many records it deletes, and how many employees it marks as left and
     * records of each other type it ends.
     *
     * @param  Collection<int, IncomingUpdate>  $updates
     */
    private static function applyDescription(Collection $updates): string
    {
        $deletes = $updates->where('kind', 'delete')->count();
        $ending = $updates->where('kind', IncomingUpdate::STATUS);
        $leavers = $ending->where('record_type', 'employees')->count();
        $ended = $ending->where('record_type', '!=', 'employees')->map(fn (IncomingUpdate $update) => [RecordTypes::noun($update->record_type), $update->endsAs()])
            ->countBy(fn (array $ends) => implode('|', $ends))
            ->map(function (int $count, string $ends) {
                [$noun, $as] = explode('|', $ends);

                return self::count($count, $noun).' '.($count === 1 ? 'is' : 'are')." marked as {$as}. ";
            })->implode('');

        return trim('Each is written to its record as if you applied it on its own. One that cannot be applied stays listed as failed with its reason, and the rest still apply. '
            .($deletes === 0 ? '' : self::count($deletes, 'record').' '.($deletes === 1 ? 'is' : 'are').' deleted. ')
            .($leavers === 0 ? '' : self::count($leavers, 'employee').' '.($leavers === 1 ? 'is' : 'are').' marked as left, and offboarding starts if your company runs it automatically. ')
            .$ended);
    }

    /**
     * What a reject confirmation says it does: an undo's updates leave their records as they are, while rejected values
     * from a source are not proposed again.
     *
     * @param  Collection<int, IncomingUpdate>  $updates
     */
    private static function rejectDescription(Collection $updates): string
    {
        $one = $updates->count() === 1;
        if ($updates->isNotEmpty() && $updates->every(fn (IncomingUpdate $update) => in_array($update->kind, ['undo', 'delete'], true))) {
            return $one ? 'The record stays as it is, and the update leaves this list.' : 'The records stay as they are, and the updates leave this list.';
        }

        return $one ? 'Nothing is written to the record, and the update leaves this list. The same values from this source are not proposed again.'
            : 'Nothing is written to their records, and they leave this list. The same values from this source are not proposed again.';
    }

    /** "1 update", "3 updates". */
    private static function count(int $count, string $noun): string
    {
        return $count.' '.Str::plural($noun, $count);
    }

    /** "waiting update" or "2 waiting updates", as a batch confirmation names them. */
    private static function waitingUpdates(int $count): string
    {
        return $count === 1 ? 'waiting update' : "{$count} waiting updates";
    }

    /**
     * Tells how a bulk apply went and moves focus to the list.
     *
     * @param  array{applied: int, failed: int, skipped: int}  $result
     */
    private function applied(array $result): void
    {
        $body = array_filter([
            $result['failed'] === 0 ? null : self::count($result['failed'], 'update').' could not be applied and '.($result['failed'] === 1 ? 'stays' : 'stay').' listed as failed with the reason.',
            $result['skipped'] === 0 ? null : self::skipped($result['skipped']),
        ]);
        Notification::make()->title("Applied {$result['applied']}")->body($body === [] ? null : implode(' ', $body))
            ->{$result['failed'] === 0 ? 'success' : 'warning'}()->send();
        $this->dispatch('incoming-update-resolved');
    }

    /**
     * Tells how a bulk reject went and moves focus to the list.
     *
     * @param  array{rejected: int, skipped: int}  $result
     */
    private function rejected(array $result): void
    {
        Notification::make()->title("Rejected {$result['rejected']}")->body($result['skipped'] === 0 ? null : self::skipped($result['skipped']))->success()->send();
        $this->dispatch('incoming-update-resolved');
    }

    /** Why some of a bulk action's updates were left as they are. */
    private static function skipped(int $count): string
    {
        return self::count($count, 'update').' left as '.($count === 1 ? 'it is' : 'they are').': already applied or rejected.';
    }

    /** The CSV to fill in for a record type the signed in person may import, named by the type's plural name. */
    private static function template(string $recordType, bool $samples): StreamedResponse
    {
        abort_unless(array_key_exists($recordType, self::importable()), 403);
        $csv = CsvTemplate::csv($recordType, $samples);

        return response()->streamDownload(fn () => print ($csv), Str::slug(self::IMPORTS[$recordType]).'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** The daily email of waiting updates, turned off or on for the person signed in. */
    public function digestAction(): Action
    {
        return Action::make('digest')->color('gray')
            ->label(fn () => IncomingDigest::label(auth()->user()->incoming_digest))
            ->action(fn (IncomingDigest $digest) => $digest->set(auth()->user(), ! auth()->user()->incoming_digest));
    }

    /**
     * The second step of an import: each column of the uploaded file with a sample value, the field it goes to, guessed
     * from its header, and its status, under tabs by status. Above them, a row for each field new records need that no
     * column goes to asks for its default value, and any other field with no column can be given one. It is confirmed only
     * once every needed field has a column or a default value, and nothing is proposed until then.
     */
    public function mapAction(): Action
    {
        $map = Action::make('map');

        return $map
            ->visible(fn () => $this->upload !== null && auth()->user()->can('imports.run'))
            ->modalHeading(fn () => 'Match the columns to '.RecordTypes::noun($this->recordType).' fields')
            ->modalDescription('Each column is matched to a field by its header. Correct any that are wrong, leave out the columns you do not want, and give a default value to a required field the file has no column for. Nothing is proposed until you import.')
            ->modalSubmitActionLabel('Import')
            ->modalSubmitAction(fn ($action) => $action->disabled(fn () => $this->stops((array) $map->getRawData())))
            ->modalWidth(Width::FiveExtraLarge)
            ->fillForm(fn () => ['columns' => ImportSpreadsheet::guess($this->recordType, $this->headers()), 'labels' => ImportSpreadsheet::labels($this->recordType, $this->headers()), 'show' => 'all', 'defaults' => [], 'extra' => []])
            ->schema(fn () => [
                SchemaView::make('livewire.imports.mapping.steps')->viewData(fn () => [
                    'file' => $this->upload?->getClientOriginalName(), 'rows' => $this->upload === null ? 0 : SpreadsheetRows::count($this->upload->getRealPath()),
                    'columns' => count($this->headers()),
                ]),
                Select::make('mapping')->label('Saved mapping')
                    ->options(fn () => $this->mappingOptions())
                    ->visible(fn () => $this->mappingOptions() !== [])
                    ->disableOptionWhen(fn (string $value) => $value === PresetMappings::COMING_SOON_KEY)
                    ->placeholder('Guessed from the headers')->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        $set('columns', $this->suggested($state));
                        $set('show', 'all');
                        $defaults = $this->savedDefaults($state);
                        $set('defaults', Arr::undot($defaults));
                        $set('extra', array_keys($defaults));
                        $this->dropCovered($get, $set);
                    }),
                SchemaView::make('livewire.imports.mapping.defaults')->gap(false)
                    ->visible(fn (Get $get) => $this->missing((array) $get('columns'), (array) $get('defaults')) !== [] || $this->otherFields((array) $get('columns'), (array) $get('defaults')) !== [])
                    ->schema(fn () => [
                        ...collect(RecordTypes::fields($this->recordType))->map(fn (string $label, string $field) => $this->defaultRow($field, $label))->values()->all(),
                        Group::make([
                            Select::make('extra')->label('Give another field a default value')->multiple()->live()
                                ->placeholder('Pick fields')->options(fn (Get $get) => $this->otherFields((array) $get('columns'), (array) $get('defaults'))),
                        ])->visible(fn (Get $get) => $this->otherFields((array) $get('columns'), (array) $get('defaults')) !== [])
                            ->extraAttributes(['class' => 'border-t border-gray-200 px-3 py-3 md:px-4 dark:border-gray-700/60']),
                    ]),
                SchemaView::make('livewire.imports.mapping.columns')->gap(false)->schema(fn () => [
                    Flex::make([
                        ToggleButtons::make('show')->label('Show')->hiddenLabel()->inline()->live()
                            ->options(fn (Get $get) => self::tabs($this->statuses((array) $get('columns'), $get('mapping'))))
                            // The tab keeps the columns it opened with, so a column mapped under it stays in view.
                            ->afterStateUpdated(function (?string $state, Get $get) {
                                $statuses = $this->statuses((array) $get('columns'), $get('mapping'));
                                $this->inView = array_values(array_filter(array_keys($statuses), fn (int $i) => self::inTab((string) $state, $statuses, $i)));
                            }),
                        Actions::make([
                            Action::make('leaveOutRest')->label('Leave out the rest')->color('gray')->size('sm')
                                ->action(function (Get $get, Set $set) {
                                    $columns = (array) $get('columns');
                                    $left = count(array_keys($this->statuses($columns, $get('mapping')), 'unmapped', true));
                                    if ($left === 0) {
                                        return;
                                    }
                                    $set('columns', array_map(fn (int $i) => blank($columns[$i] ?? null) ? self::SKIP : $columns[$i], array_keys($this->headers())));
                                    $set('show', 'all');
                                    Notification::make()->title('Left out '.self::count($left, 'column'))->success()->send();
                                }),
                            Action::make('clearAll')->label('Clear all')->color('gray')->size('sm')
                                ->action(function (Get $get, Set $set) {
                                    $set('columns', array_fill(0, count($this->headers()), null));
                                    $set('show', 'all');
                                    $this->dropCovered($get, $set);
                                }),
                            Action::make('autoMap')->label('Auto map')->color('gray')->size('sm')->icon('heroicon-m-sparkles')
                                ->action(function (Get $get, Set $set) {
                                    $set('columns', $this->suggested($get('mapping')));
                                    $set('show', 'all');
                                    $this->dropCovered($get, $set);
                                }),
                        ])->key('column_tools')->grow(false),
                    ])->from('sm')->extraAttributes(['class' => 'px-3 py-3 md:px-4']),
                    SchemaView::make('livewire.imports.mapping.head'),
                    ...collect($this->headers())->map(fn (string $header, int $i) => SchemaView::make('livewire.imports.mapping.row')
                        ->key("column-{$i}")
                        // A column outside the tab shown is hidden, and still imported.
                        ->visible(fn (Get $get) => $this->shown($get, $i))->dehydratedWhenHidden()
                        ->viewData(fn (Get $get) => ['index' => $i, 'letter' => self::letter($i), 'header' => self::header($header, $i), 'sample' => $this->sample($i, (array) $get('columns'), $get('mapping')),
                            'status' => $this->statuses((array) $get('columns'), $get('mapping'))[$i]])
                        ->schema([
                            Select::make("columns.{$i}")->label(self::header($header, $i))->hiddenLabel()->live()->dehydratedWhenHidden()
                                ->extraInputAttributes(['aria-describedby' => "mapping-column-{$i}-sample mapping-column-{$i}-status"])
                                ->afterStateUpdated(function (Get $get, Set $set) {
                                    if (! array_key_exists((string) $get('show'), self::tabs($this->statuses((array) $get('columns'), $get('mapping'))))) {
                                        $set('show', 'all');
                                    }
                                    $this->dropCovered($get, $set);
                                })
                                ->options([self::SKIP => 'Leave out', ...$this->fieldOptions()])
                                ->placeholder('Pick a field'),
                            // A field several columns go to gives each column's values its own label.
                            TextInput::make("labels.{$i}")->label(fn (Get $get) => $this->labelOf((string) $get("columns.{$i}"), $header, $i))->hiddenLabel()
                                ->extraInputAttributes(fn (Get $get) => ['aria-label' => $this->labelOf((string) $get("columns.{$i}"), $header, $i)])
                                ->prefix('Label')->placeholder('Label, such as Wi-Fi')->maxLength(60)->dehydratedWhenHidden()
                                ->visible(fn (Get $get) => in_array($get("columns.{$i}"), RecordTypes::get($this->recordType)['several'] ?? [], true)),
                        ]))->all(),
                    SchemaView::make('livewire.imports.mapping.empty')
                        ->visible(fn (Get $get) => ! collect(array_keys($this->headers()))->contains(fn (int $i) => $this->shown($get, $i)))
                        ->viewData(fn (Get $get) => ['tab' => (string) $get('show')]),
                    SchemaView::make('livewire.imports.mapping.summary')->viewData(fn (Get $get) => $this->summary((array) $get('columns'), $get('mapping'), $this->defaultsOf((array) $get('columns'), (array) $get('defaults'), (array) $get('extra')))),
                ]),
                TextInput::make('save_as')->label('Save this mapping as')->maxLength(100)
                    ->helperText(fn () => 'Optional. Offered by this name on your next '.RecordTypes::noun($this->recordType).' import; a mapping with the same name is replaced.'),
            ])
            ->action(function (array $data, ImportSpreadsheet $import, ImportMappings $mappings, Action $action) {
                $headers = $this->headers();
                $columns = self::fieldsOf((array) ($data['columns'] ?? []), count($headers));
                $defaults = $this->defaultsOf((array) ($data['columns'] ?? []), (array) ($data['defaults'] ?? []), (array) ($data['extra'] ?? []));
                try {
                    ImportSpreadsheet::check($this->recordType, $columns, $this->matchOn, $defaults, $this->equipmentTypes($columns, $defaults), auth()->user());
                    if (filled($data['save_as'] ?? null)) {
                        $mappings->save(auth()->user(), $this->recordType, $data['save_as'], $headers, $columns, $defaults);
                        $this->dispatch('import-mapping-saved');
                    }
                    $import(auth()->user(), $this->recordType, $this->upload->getRealPath(), $columns, $this->matchOn, (array) ($data['labels'] ?? []), $defaults);
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                    // The modal stays open to correct the mapping.
                    $action->halt();
                }
                $this->upload->delete();
                $this->upload = null;
                $this->dispatch('incoming-updates-received');
                Notification::make()->title('Import started')->body('Its progress shows above the list. You can leave this page while it runs; how it ended shows here when you come back.')->success()->send();
            });
    }

    /** The row of one field no column goes to, shown while new records need it or the person picked it, asking for its default value. */
    private function defaultRow(string $field, string $label): SchemaView
    {
        $settable = array_key_exists($field, $this->settableFields());
        $refused = $this->once('refused', fn () => EmployeeCells::of($this->recordType, auth()->user())->refused(RecordTypes::fields($this->recordType)))[$field] ?? null;
        $index = Str::slug(str_replace(['.', '_'], '-', $field));
        $name = "Default for {$label}";
        $error = fn (Get $get) => $this->defaultErrors((array) $get('columns'), (array) $get('defaults'), (array) $get('extra'))[$field] ?? null;
        $described = fn (Get $get) => $error($get) === null ? ['aria-describedby' => "mapping-default-{$index}-status"]
            : ['aria-describedby' => "mapping-default-{$index}-status mapping-default-{$index}-error", 'aria-invalid' => 'true'];
        $options = fn () => $this->once("options {$field}", fn () => ['list' => RecordTypes::options(auth()->user(), $this->recordType, $field)])['list'];

        return SchemaView::make('livewire.imports.mapping.default')->key("default-{$index}")
            ->visible(fn (Get $get) => in_array($field, $this->defaultFields((array) $get('columns'), (array) $get('defaults'), (array) $get('extra')), true))
            ->viewData(fn (Get $get) => ['index' => $index, 'label' => $label, 'error' => $error($get), 'refused' => $refused,
                'need' => match (true) {
                    in_array($field, $this->once('required', fn () => RecordTypes::required($this->recordType)), true) => 'required',
                    in_array($field, $this->neededFields((array) $get('columns'), (array) $get('defaults')), true) => ($of = $this->typesNeeding($field, (array) $get('columns'), (array) $get('defaults'))) === [] ? 'required for new' : 'required for '.Arr::join($of, ', ', ' and '),
                    default => null,
                },
                'status' => match (true) {
                    $refused !== null => 'refused',
                    ! $settable => 'column',
                    $error($get) !== null => 'invalid',
                    filled($get("defaults.{$field}")) => 'set',
                    in_array($field, $this->neededFields((array) $get('columns'), (array) $get('defaults')), true) => 'value',
                    default => 'blank',
                }])
            ->schema(fn () => match (true) {
                ! $settable => [],
                $options() !== null => [Select::make("defaults.{$field}")->label($name)->hiddenLabel()->live()->options($options)
                    // The default type decides which fields of some types are asked for.
                    ->afterStateUpdated(fn (Get $get, Set $set) => $this->dropCovered($get, $set))
                    ->placeholder('Pick a default value')->extraInputAttributes($described)],
                default => [TextInput::make("defaults.{$field}")->label($name)->hiddenLabel()->live(onBlur: true)->placeholder('Type a default value')
                    ->type(RecordTypes::isDate($this->recordType, $field) ? 'date' : 'text')->extraInputAttributes($described)],
            });
    }

    /** @var array<string, array<array-key, mixed>> what the matching step works out about the record type and its columns, within a request */
    private array $worked = [];

    /**
     * Works something out once a request for the record type being imported.
     *
     * @template T of array
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function once(string $what, callable $work): array
    {
        return $this->worked["{$this->recordType} {$what}"] ??= $work();
    }

    /**
     * The fields every row, each new record or one of the equipment types in the import needs, in the order of the fields.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private function neededFields(array $columns, array $defaults): array
    {
        $types = $this->equipmentTypes($columns, $defaults);

        return $this->once('needed '.serialize($types), fn () => array_values(array_intersect(array_keys(RecordTypes::fields($this->recordType)), [...RecordTypes::required($this->recordType), ...$this->requiredForNewFields($types)])));
    }

    /**
     * The names of the equipment types the import's rows are of: those in the column going to Type, else the default type.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private function equipmentTypes(array $columns, array $defaults): array
    {
        if ($this->upload === null) {
            return [];
        }
        $type = is_string($defaults['type'] ?? null) ? $defaults['type'] : '';
        $fields = self::fieldsOf($columns, count($this->headers()));

        return $this->once('types '.json_encode([$this->upload->getFilename(), array_search('type', $fields, true), $type]),
            fn () => ImportSpreadsheet::equipmentTypes($this->recordType, $this->upload->getRealPath(), $fields, ['type' => $type]));
    }

    /**
     * The equipment types in the import that have a field only some types have; none for a field every type has.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private function typesNeeding(string $field, array $columns, array $defaults): array
    {
        $types = $this->equipmentTypes($columns, $defaults);

        return $this->once('types with '.serialize($types), fn () => RecordTypes::typesWith($this->recordType, $types))[$field] ?? [];
    }

    /**
     * Why the default value typed for a field does not fit it, by field.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @param  array<int, mixed>  $extra  the other fields picked
     * @return array<string, string>
     */
    private function defaultErrors(array $columns, array $defaults, array $extra): array
    {
        $typed = $this->defaultsOf($columns, $defaults, $extra);

        return $this->once('errors '.serialize($typed), function () use ($typed) {
            try {
                ImportSpreadsheet::defaults(auth()->user(), $this->recordType, [], $typed);

                return [];
            } catch (ValidationException $e) {
                return array_map(fn (array $messages) => $messages[0], $e->errors());
            }
        });
    }

    /** @return array<string, string> the fields of the type being imported that take a default value, by label */
    private function settableFields(): array
    {
        return $this->once('settable', fn () => RecordTypes::settable(auth()->user(), $this->recordType));
    }

    /**
     * The needed fields no column goes to.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private function missing(array $columns, array $defaults): array
    {
        return array_values(array_diff($this->neededFields($columns, $defaults), $this->coveredBy($columns)));
    }

    /**
     * The other fields that take a default value and no column goes to, by label, less those no equipment type in the
     * import has.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @return array<string, string>
     */
    private function otherFields(array $columns, array $defaults): array
    {
        $types = $this->equipmentTypes($columns, $defaults);
        $aside = [...$this->neededFields($columns, $defaults), ...$this->coveredBy($columns),
            ...$this->once('of other types '.serialize($types), fn () => RecordTypes::ofOtherTypes($this->recordType, $types))];

        return array_diff_key($this->settableFields(), array_flip($aside));
    }

    /**
     * The fields with a row for a default value: the needed ones no column goes to, and the others picked.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @param  array<int, mixed>  $extra  the other fields picked
     * @return list<string>
     */
    private function defaultFields(array $columns, array $defaults, array $extra): array
    {
        return [...$this->missing($columns, $defaults), ...array_values(array_intersect(array_keys($this->otherFields($columns, $defaults)), $extra))];
    }

    /**
     * The default values typed for the fields that have a row, by field, blank ones left out.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, mixed>  $defaults
     * @param  array<int, mixed>  $extra  the other fields picked
     * @return array<string, string>
     */
    private function defaultsOf(array $columns, array $defaults, array $extra): array
    {
        $typed = array_intersect_key(Arr::dot($defaults), array_flip($this->defaultFields($columns, $defaults, $extra)));

        return array_map(strval(...), array_filter($typed, fn (mixed $value) => is_scalar($value) && filled($value)));
    }

    /**
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @return list<string> the fields the columns give rows a value for
     */
    private function coveredBy(array $columns): array
    {
        return $this->once('covered '.serialize($columns), fn () => ImportSpreadsheet::covered($this->recordType, self::fieldsOf($columns, count($this->headers()))));
    }

    /** Clears the default value of each field a column now goes to, and unpicks each other field that can no longer be picked. */
    private function dropCovered(Get $get, Set $set): void
    {
        $covered = $this->coveredBy((array) $get('columns'));
        foreach (array_intersect(array_keys(Arr::dot((array) $get('defaults'))), $covered) as $field) {
            $set("defaults.{$field}", null);
        }
        $set('extra', array_values(array_intersect((array) $get('extra'), array_keys($this->otherFields((array) $get('columns'), (array) $get('defaults'))))));
    }

    /**
     * The default values the saved mapping picked was saved with, those its field no longer takes or offers left out.
     *
     * @return array<string, string>
     */
    private function savedDefaults(?string $mapping): array
    {
        $saved = $mapping === null ? null : ImportMapping::query()->where('record_type', $this->recordType)->where('public_id', $mapping)->first();

        return array_filter($saved->defaults ?? [], function (string $value, string $field) {
            $options = array_key_exists($field, $this->settableFields()) ? RecordTypes::options(auth()->user(), $this->recordType, $field) : [];

            return $options === null || array_key_exists($value, $options);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** The name of a column's label input: the field it goes to and the column's header ("MAC address label for Wi-Fi MAC"). */
    private function labelOf(string $field, string $header, int $i): string
    {
        return (RecordTypes::fields($this->recordType)[$field] ?? 'Column').' label for '.self::header($header, $i);
    }

    /** @return array<string, array<string, string>> the company's saved mappings and the ready-made ones for the record type being imported, by name, with Hudu's shown as coming soon */
    private function mappingOptions(): array
    {
        return array_filter([
            'Saved by your company' => ImportMapping::query()->where('record_type', $this->recordType)->orderBy('name')->pluck('name', 'public_id')->all(),
            'Ready-made for exports from other tools' => [...PresetMappings::options($this->recordType), ...PresetMappings::comingSoon($this->recordType)],
        ]);
    }

    /** @return list<string> the uploaded file's headers */
    private function headers(): array
    {
        return $this->upload === null ? [] : ImportSpreadsheet::headers($this->upload->getRealPath());
    }

    /**
     * The fields the uploaded file's columns are mapped to on their own: from the saved mapping picked, else guessed from
     * their headers.
     *
     * @return list<?string>
     */
    private function suggested(?string $mapping): array
    {
        $saved = $mapping === null ? null : ImportMapping::query()->where('record_type', $this->recordType)->where('public_id', $mapping)->first()
            ?? PresetMappings::find($this->recordType, $mapping, $this->headers());

        return $saved?->columnsFor($this->headers()) ?? ImportSpreadsheet::guess($this->recordType, $this->headers());
    }

    /**
     * The fields of the record type being imported that only a row adding a record must have.
     *
     * @param  list<string>  $types  the equipment types the rows are of
     * @return list<string>
     */
    private function requiredForNewFields(array $types = []): array
    {
        return array_values(array_diff(RecordTypes::requiredForNew($this->recordType, $types), RecordTypes::required($this->recordType)));
    }

    /** @return array<string, string> the fields a column can go to, by label, those every row or each new record needs marked */
    private function fieldOptions(): array
    {
        return $this->once('options', function () {
            $required = RecordTypes::required($this->recordType);
            $forNew = $this->requiredForNewFields();

            return collect(RecordTypes::fields($this->recordType))->map(fn (string $label, string $field) => match (true) {
                in_array($field, $required, true) => "{$label} (required)",
                in_array($field, $forNew, true) => "{$label} (required for new)",
                default => $label,
            })->all();
        });
    }

    /** @var array<string, list<string>> the columns' statuses by the mapping they were worked out for, within a request */
    private array $statuses = [];

    /**
     * Each column's status: auto (mapped as suggested), mapped (by the person), unmapped, skipped (left out by the
     * person) or duplicated (sent to a field that takes one column, which another column also goes to).
     *
     * @param  array<int, ?string>  $columns  the field each column goes to, or SKIP
     * @return list<string>
     */
    private function statuses(array $columns, ?string $mapping): array
    {
        return $this->statuses[serialize([$columns, $mapping])] ??= (function () use ($columns, $mapping) {
            $suggested = $this->suggested($mapping);
            $several = RecordTypes::get($this->recordType)['several'] ?? [];
            $counts = array_count_values(array_filter($columns, fn ($field) => is_string($field) && $field !== '' && $field !== self::SKIP && ! in_array($field, $several, true)));

            return array_map(fn (int $i) => match (true) {
                ($columns[$i] ?? null) === self::SKIP => 'skipped',
                blank($columns[$i] ?? null) => 'unmapped',
                ($counts[$columns[$i]] ?? 0) > 1 => 'duplicated',
                $columns[$i] === ($suggested[$i] ?? null) => 'auto',
                default => 'mapped',
            }, array_keys($this->headers()));
        })();
    }

    /**
     * Whether the import would refuse the matching step's fields as they are.
     *
     * @param  array<string, mixed>  $data
     */
    private function stops(array $data): bool
    {
        $columns = (array) ($data['columns'] ?? []);

        return $this->problem($columns, $this->defaultsOf($columns, (array) ($data['defaults'] ?? []), (array) ($data['extra'] ?? []))) !== null;
    }

    /**
     * Why the import would refuse the mapping, else null.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @param  array<string, string>  $defaults  the default value of each field no column goes to
     */
    private function problem(array $columns, array $defaults): ?string
    {
        try {
            ImportSpreadsheet::check($this->recordType, self::fieldsOf($columns, count($this->headers())), $this->matchOn, $defaults, $this->equipmentTypes($columns, $defaults), auth()->user());

            return null;
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }
    }

    /**
     * The columns as the import takes them: the field each goes to, or null for one unmapped or left out.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     * @return list<?string>
     */
    private static function fieldsOf(array $columns, int $count): array
    {
        return array_map(fn (int $i) => is_string($columns[$i] ?? null) && $columns[$i] !== '' && $columns[$i] !== self::SKIP ? $columns[$i] : null, array_keys(array_fill(0, $count, null)));
    }

    /**
     * What the mapping step says under the columns: what stops the import, else how many columns are mapped and the
     * fields rows are matched on, and the column or the default value each field a row or a new record needs comes from.
     *
     * @param  array<int, ?string>  $columns  the field each column goes to, or SKIP
     * @param  array<string, string>  $defaults  the default value of each field no column goes to
     * @return array{problem: ?string, mapped: string, matched: string, leftOut: bool, required: list<array{label: string, from: ?string}>, requiredForNew: list<array{label: string, from: ?string}>}
     */
    private function summary(array $columns, ?string $mapping, array $defaults): array
    {
        $headers = $this->headers();
        $fields = self::fieldsOf($columns, count($headers));
        $statuses = $this->statuses($columns, $mapping);
        $labels = RecordTypes::fields($this->recordType);
        $type = RecordTypes::get($this->recordType);

        $problem = $this->problem($columns, $defaults);

        $covered = ImportSpreadsheet::covered($this->recordType, $fields);
        $keys = array_values(array_intersect($this->matchOn === null ? $type['keys'] : [$this->matchOn], $covered));
        $matched = $this->matchOn === null && isset($type['keys_label']) ? $type['keys_label'] : implode(', then ', array_map(fn (string $key) => $labels[$key], $keys));
        $checkboxes = RecordTypes::checkboxes($this->recordType);
        $employees = EmployeeCells::of($this->recordType, auth()->user());
        $needed = fn (string $field) => ['label' => $labels[$field], 'from' => $this->sourceColumns($field, $fields)
            ?? (isset($defaults[$field]) ? 'default '.($employees->name($field, $defaults[$field]) ?? RecordTypes::shown($this->recordType, $field, $defaults[$field], $checkboxes)) : null)];

        return [
            'problem' => $problem,
            'mapped' => count(array_filter($fields)).' of '.count($headers).' columns mapped.',
            'matched' => "Rows are matched on {$matched}.",
            'leftOut' => array_intersect($statuses, ['unmapped', 'skipped']) !== [],
            'required' => array_map($needed, RecordTypes::required($this->recordType)),
            'requiredForNew' => array_map($needed, $this->requiredForNewFields($this->equipmentTypes($columns, $defaults))),
        ];
    }

    /**
     * The columns a field takes its value from, as "column B" or "columns B and C": those mapped to it, or to a field it
     * is joined from. Null when there are none.
     *
     * @param  list<?string>  $fields  the field each column goes to
     */
    private function sourceColumns(string $field, array $fields): ?string
    {
        $from = [$field, ...RecordTypes::get($this->recordType)['joins'][$field] ?? []];
        $letters = array_map(self::letter(...), array_keys(array_filter($fields, fn (?string $mapped) => in_array($mapped, $from, true))));

        return match (count($letters)) {
            0 => null,
            1 => "column {$letters[0]}",
            default => 'columns '.Arr::join($letters, ', ', ' and '),
        };
    }

    /**
     * The tabs of the mapping step with how many columns each holds: all, unmapped and mapped always, skipped and
     * duplicated while a column is.
     *
     * @param  list<string>  $statuses
     * @return array<string, string>
     */
    private static function tabs(array $statuses): array
    {
        $count = fn (string ...$of) => count(array_filter($statuses, fn (string $status) => in_array($status, $of, true)));
        $tabs = ['all' => 'All ('.count($statuses).')', 'unmapped' => 'Unmapped ('.$count('unmapped').')', 'mapped' => 'Mapped ('.$count('auto', 'mapped').')'];
        foreach (['skipped' => 'Skipped', 'duplicated' => 'Duplicated'] as $status => $label) {
            if ($count($status) > 0) {
                $tabs[$status] = "{$label} ({$count($status)})";
            }
        }

        return $tabs;
    }

    /**
     * Whether a column shows under the tab picked. A tab no longer offered shows every column.
     *
     * @param  list<string>  $statuses
     */
    private static function inTab(string $tab, array $statuses, int $column): bool
    {
        $status = $statuses[$column] ?? null;

        return match (array_key_exists($tab, self::tabs($statuses)) ? $tab : 'all') {
            'all' => true,
            'mapped' => in_array($status, ['auto', 'mapped'], true),
            default => $status === $tab,
        };
    }

    /**
     * Whether a column shows on the mapping step: every column under All, else the columns the tab picked opened with.
     * A tab no longer offered shows every column.
     */
    private function shown(Get $get, int $column): bool
    {
        $tab = (string) $get('show');

        return $tab === 'all' || ! array_key_exists($tab, self::tabs($this->statuses((array) $get('columns'), $get('mapping'))))
            || in_array($column, $this->inView, true);
    }

    /** @var list<string>|null the uploaded file's sample values, read once a request */
    private ?array $samples = null;

    /** @return list<string> a sample value of each of the uploaded file's columns */
    private function samples(): array
    {
        return $this->samples ??= $this->upload === null ? [] : ImportSpreadsheet::samples($this->upload->getRealPath());
    }

    /**
     * A column's sample value, or "Hidden" when the column goes, or is suggested to go, to a secret field.
     *
     * @param  array<int, mixed>  $columns  the field each column goes to, or SKIP
     */
    private function sample(int $column, array $columns, ?string $mapping): string
    {
        $sample = $this->samples()[$column] ?? '';
        $secret = collect([$columns[$column] ?? null, $this->suggested($mapping)[$column] ?? null])
            ->contains(fn ($field) => is_string($field) && RecordTypes::isSecret($this->recordType, $field));

        return $sample !== '' && $secret ? 'Hidden' : $sample;
    }

    /** A column's header, or its position when the header is blank. */
    private static function header(string $header, int $i): string
    {
        return $header === '' ? 'Column '.($i + 1) : $header;
    }

    /** A column's letter as a spreadsheet names it: A to Z, then AA. */
    private static function letter(int $i): string
    {
        return ($i >= 26 ? self::letter(intdiv($i, 26) - 1) : '').chr(65 + $i % 26);
    }

    /**
     * The fields a record type matches rows on, in order, as the importer reads them.
     */
    private static function keysLabel(string $recordType): string
    {
        if (! array_key_exists($recordType, self::IMPORTS)) {
            return '';
        }
        $type = RecordTypes::get($recordType);
        if (isset($type['keys_label'])) {
            return $type['keys_label'];
        }
        $labels = array_map(fn (string $key) => $type['fields'][$key], $type['keys']);

        return ucfirst(RecordTypes::midSentence(implode(', then ', $labels)));
    }

    /** How many rows a file of a record type may have, the columns it may carry by their labels, and what they must hold. */
    private static function columnsHint(string $recordType): string
    {
        if (! array_key_exists($recordType, self::IMPORTS)) {
            return '';
        }

        $cap = (int) config("import.spreadsheet_rows.{$recordType}");

        $note = $recordType === 'links' && app(Tenancy::class)->tenant()->managesClients() ? self::LINKS_FOR_CLIENTS : (self::COLUMN_NOTES[$recordType] ?? '');

        return trim('Up to '.Number::format($cap).' rows. Columns: '.implode(', ', RecordTypes::get($recordType)['fields']).'. '.$note);
    }

    /** @return array<string, string> the fields an importer may match a record type's rows on instead, by label */
    private static function matchOptions(string $recordType): array
    {
        if (! array_key_exists($recordType, self::IMPORTS)) {
            return [];
        }
        $type = RecordTypes::get($recordType);

        return array_intersect_key($type['fields'], array_flip($type['match']));
    }

    /**
     * The heading asking to end a record a source no longer sends: "Let shop.test go?" or "Mark Wiki Hosting as
     * Canceled?".
     */
    private static function endHeading(IncomingUpdate $update): string
    {
        $name = self::recordName($update) ?? 'this '.RecordTypes::noun($update->record_type);

        return $update->endsAs() === 'let go' ? "Let {$name} go?" : "Mark {$name} as {$update->endsAs()}?";
    }

    /**
     * The record an update is for, as its values class describes it, else by its name, else by the first key it has a
     * value for with that key's label ("Asset tag IT-9"), or null for a new record.
     */
    private static function recordName(IncomingUpdate $update): ?string
    {
        $record = $update->kind === 'new' ? null : $update->record();
        $type = RecordTypes::get($update->record_type);
        $name = $record !== null && isset($type['values']) && method_exists($type['values'], 'described') ? $type['values']::described($record) : null;
        foreach ($name === null ? array_unique(['name', ...$type['keys']]) : [] as $field) {
            $value = (string) $record?->getAttribute($field);
            if ($value !== '') {
                return $field === 'name' ? $value : "{$type['fields'][$field]} {$value}";
            }
        }

        return $name;
    }

    /**
     * The record a change is for, as its name and, on a phone, where the Source, Kind and State columns are
     * hidden, its kind, its source and who applied it or that it failed.
     */
    private static function recordDescription(IncomingUpdate $update): HtmlString
    {
        $name = self::recordName($update);
        $kind = (self::KINDS[$update->kind] ?? $update->kind).', from '.app(Sources::class)->get($update->source)->name;

        $by = $update->resolved_by_user_id === null ? 'automatically' : ($update->resolvedBy === null ? null : "by {$update->resolvedBy->name}");
        $applied = match ($update->state) {
            IncomingUpdate::APPLIED => '<span class="block md:hidden">'.e($by === null ? 'Applied' : "Applied {$by}").'</span>',
            IncomingUpdate::FAILED => '<span class="block md:hidden">Failed</span>',
            default => '',
        };

        return new HtmlString(($name === null ? '' : '<span class="block">'.e($name).'</span>').'<span class="block md:hidden">'.e($kind).'</span>'.$applied);
    }

    /** Who applied an update: the person, the company API token, or its source when it applied automatically. */
    private static function resolvedBy(IncomingUpdate $update): ?string
    {
        if ($update->state !== IncomingUpdate::APPLIED) {
            return null;
        }

        if ($update->resolved_by_api_token_id !== null) {
            return $update->resolvedByToken !== null ? "By {$update->resolvedByToken->label()}" : null;
        }
        if ($update->resolved_by_user_id === null) {
            return 'Automatically, from '.app(Sources::class)->get($update->source)->name;
        }

        return $update->resolvedBy !== null ? "By {$update->resolvedBy->name}" : null;
    }

    public function render(): View
    {
        $imports = self::ownImports()->whereNotIn('public_id', session(self::DISMISSED, []))
            ->where(fn (Builder $query) => $query->whereIn('state', ['queued', 'running', 'completing'])->orWhere('updated_at', '>=', now()->subDay()))
            ->latest('id')->get();
        $running = $imports->filter(fn (ImportBatch $import) => in_array($import->state, ['queued', 'running'], true));
        // An import that ended since the last render has proposed its updates, so the sidebar count redraws.
        if (array_diff($this->runningImports, $running->pluck('public_id')->all()) !== []) {
            $this->dispatch('incoming-updates-received');
        }
        $this->runningImports = $running->pluck('public_id')->values()->all();

        // The client's spreadsheet imports whose rows still wait for review, for anyone who may import their records.
        $reviews = ! auth()->user()->can('imports.run') ? collect() : ImportBatch::query()->where('source', 'spreadsheet')->where('state', 'done')
            ->whereIn('record_type', RecordTypes::viewableBy(auth()->user()))->whereHas('rows')->withCount('rows')->with('startedBy')->latest('id')->get();

        return view('livewire.imports.incoming-updates', [
            'running' => $running,
            'reviews' => $reviews,
            'ended' => $imports->filter(fn (ImportBatch $import) => ($import->state === 'failed' || ($import->state === 'done' && $import->failure === null)) && $import->results === null),
            // An undo filtered on lists the records it kept.
            'keptBy' => ($batch = $this->filteredBatch()) !== null && ($batch->kept ?? []) !== [] ? $batch : null,
            // A completion that failed as a whole leaves its import under review, with why.
            'completions' => $imports->filter(fn (ImportBatch $import) => $import->state === 'completing' || ($import->state === 'done' && $import->failure !== null)
                || ($import->results !== null && in_array($import->state, ['done', 'completed'], true))),
            'records' => fn (ImportBatch $import) => RecordTypes::noun($import->record_type, plural: true),
        ]);
    }
}

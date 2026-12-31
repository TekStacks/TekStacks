<?php

namespace App\Livewire\Imports;

use App\Filament\Action;
use App\Imports\DiscardImport;
use App\Imports\EmployeeCells;
use App\Imports\RecordTypes;
use App\Imports\RecordWriters;
use App\Imports\ReviewImportRow;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Support\CsvCell;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The review of a spreadsheet import's rows before it is completed: each row as the file read it with the edits and
 * decisions made on it, under tabs for every row, those ready, conflicts, those that need fixing, those changed here,
 * those naming a list value the company lacks and those skipped, searched and paged on the server. Rows can be ticked
 * across tabs and pages to set one field on all of them. Opening a row shows
 * the record it changes beside it, to copy a current value or type one, and its decisions. Needs imports.run and the
 * permission to see the record type, in one client. Nothing is written to records here: Review changes shows what
 * completing writes. The import can be discarded, and every row downloaded as CSV.
 */
#[Layout('layouts::tenant')]
#[Title('Review the import')]
class ReviewImport extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** The tabs, by key, with their labels. */
    public const TABS = ['all' => 'All rows', 'ready' => 'Ready', 'conflicts' => 'Conflicts', 'fixing' => 'Needs fixing', 'changed' => 'Changed',
        'proposed' => 'Proposed', 'skipped' => 'Skipped'];

    /** The page sizes offered. */
    public const PAGE_SIZES = [10, 25, 50, 100];

    /** The public id of the import under review. */
    #[Locked]
    public string $batchId = '';

    #[Url]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public int $page = 1;

    public int $perPage = 25;

    /** @var list<string> the public ids of the rows opened */
    public array $open = [];

    /** @var list<string> the public ids of the rows ticked, on any page */
    public array $ticked = [];

    /** Whether every row on the page shown that can be ticked is. */
    public bool $pageTicked = false;

    /** How many rows a choice for all settles, once counted in this request. */
    private ?int $awaiting = null;

    public function mount(ImportBatch $batch): void
    {
        $this->batchId = $batch->public_id;
        $this->batch();
    }

    public function updatedTab(): void
    {
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'all';
        $this->page = 1;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, self::PAGE_SIZES, true) ? $this->perPage : 25;
        $this->page = 1;
    }

    /** Ticks every row on the page shown, or unticks them. */
    public function updatedPageTicked(bool $ticked): void
    {
        $page = self::tickable($this->sheet($this->batch())['visible']);
        $this->ticked = $ticked ? array_values(array_unique([...$this->ticked, ...$page])) : array_values(array_diff($this->ticked, $page));
    }

    /** Ticks every row the tab and search show, on every page. */
    public function tickAll(): void
    {
        $this->ticked = array_values(array_unique([...$this->ticked, ...self::tickable($this->sheet($this->batch())['filtered'])]));
        $this->focus('tick-page');
    }

    /** Unticks every row, on any page. */
    public function untickAll(): void
    {
        $this->ticked = [];
        $this->focus('tick-page');
    }

    /**
     * The public ids of the rows that can be ticked: those not skipped.
     *
     * @param  Collection<int, ImportRow>  $rows
     * @return list<string>
     */
    private static function tickable(Collection $rows): array
    {
        return $rows->reject(fn (ImportRow $row) => $row->skipped)->pluck('public_id')->values()->all();
    }

    /** Opens a row, or closes it when it is open. */
    public function toggle(string $row): void
    {
        $this->open = in_array($row, $this->open, true) ? array_values(array_diff($this->open, [$row])) : [...$this->open, $row];
        $this->focus("row-{$row}");
    }

    /** Opens the row with the line number given, on its page of every row, as a repeated row's Edit row N asks. */
    public function editRow(int $line): void
    {
        $batch = $this->batch();
        $row = ImportRow::query()->where('import_batch_id', $batch->getKey())->where('row', $line)->first();
        if ($row === null) {
            return;
        }
        $this->tab = 'all';
        $this->search = '';
        $before = ImportRow::query()->where('import_batch_id', $batch->getKey())->where('row', '<', $line)->count();
        $this->page = intdiv($before, $this->perPage) + 1;
        $this->open = array_values(array_unique([...$this->open, $row->public_id]));
        $this->focus("row-{$row->public_id}", true);
    }

    /** Moves to the page of rows before. */
    public function previousPage(): void
    {
        $this->page = max(1, $this->page - 1);
        $this->focus('rows');
    }

    /** Moves to the page of rows after; the render keeps it within the pages there are. */
    public function nextPage(): void
    {
        $this->page++;
        $this->focus('rows');
    }

    /** Asks the page to move focus to the element named: when the control that had it is gone, or always when forced. */
    private function focus(string $id, bool $force = false): void
    {
        $force ? $this->dispatch('review-focus', id: $id, force: true) : $this->dispatch('review-focus', id: $id);
    }

    /** Saves the value typed for a field of a row, as the field is left. A secret field shows blank, so blank leaves it as it is. */
    public function edit(string $row, string $field, ?string $value): void
    {
        $this->review(function (ReviewImportRow $review, ImportRow $found, ImportBatch $batch) use ($field, $value) {
            if (trim((string) $value) === '' && array_key_exists($field, RecordTypes::fields($batch->record_type)) && RecordTypes::isSecret($batch->record_type, $field)) {
                return;
            }
            $review->edit(auth()->user(), $found, $field, $value);
        }, $row);
        $this->focus("field-{$row}-{$field}");
    }

    /** Copies the value the row's record holds for a field over the imported one. */
    public function copy(string $row, string $field): void
    {
        $this->review(function (ReviewImportRow $review, ImportRow $found, ImportBatch $batch) use ($field) {
            $type = $batch->record_type;
            $record = $found->record_id === null ? null : RecordWriters::MODELS[$type]::query()->whereKey($found->record_id)->first();
            if ($record === null || RecordTypes::isSecret($type, $field) || ! array_key_exists($field, RecordTypes::fields($type))) {
                return;
            }
            $current = RecordTypes::current($type, $record, $field, RecordTypes::checkboxes($type));
            $current = $current === null ? null : EmployeeCells::of($type, auth()->user())->cell($field, $current);
            if ($current !== null && RecordTypes::copyable($type, $field, $current)) {
                $review->edit(auth()->user(), $found, $field, $current);
            }
        }, $row);
        $this->focus("field-{$row}-{$field}");
    }

    /** Chooses the existing or the imported value for every field of a row where they differ. */
    public function choose(string $row, string $choice): void
    {
        $this->review(fn (ReviewImportRow $review, ImportRow $found) => $review->choose(auth()->user(), $found, $choice), $row);
        $this->focus("row-{$row}");
    }

    /** Picks the record a row changes by its place among those it matches, or null to create it as new. */
    public function pick(string $row, ?int $match): void
    {
        $this->review(function (ReviewImportRow $review, ImportRow $found, ImportBatch $batch) use ($match) {
            $id = $match === null ? null : ($found->candidates[$match] ?? 0);
            $record = $id === null ? null : RecordWriters::MODELS[$batch->record_type]::query()->whereKey($id)->first();
            if ($match !== null && $record === null) {
                throw ValidationException::withMessages(['record' => 'Pick one of the records this row matches.']);
            }
            $review->pick(auth()->user(), $found, $record);
        }, $row);
        $this->focus("row-{$row}");
    }

    /** Uses the imported value on every row with fields to decide, after confirming how many. */
    public function useAllImportedAction(): Action
    {
        return $this->chooseAllAction('useAllImported', 'imported', 'Use all imported');
    }

    /** Keeps the existing value on every row with fields to decide, after confirming how many. */
    public function keepAllExistingAction(): Action
    {
        return $this->chooseAllAction('keepAllExisting', 'existing', 'Keep all existing');
    }

    private function chooseAllAction(string $name, string $choice, string $label): Action
    {
        $count = fn () => $this->awaiting();
        $rows = fn () => Number::format($count()).' '.Str::plural('row', $count());

        return Action::make($name)->label($label)->color('gray')->size('sm')
            ->disabled(fn () => $count() === 0)
            ->requiresConfirmation()
            ->modalHeading(fn () => "{$label} on {$rows()}?")
            ->modalDescription(fn () => $choice === 'existing'
                ? "This keeps the record's value in every field where the record and the file differ and no choice is made yet, on {$rows()}. Blank fields on a record are still filled."
                : "This uses the file's value in every field where the record and the file differ and no choice is made yet, on {$rows()}. Nothing is written to records until the import is completed.")
            ->modalSubmitActionLabel($label)
            ->action(function () use ($choice) {
                try {
                    $settled = app(ReviewImportRow::class)->chooseAll(auth()->user(), $this->batch(), $choice);
                } catch (AuthorizationException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                $this->awaiting = null;
                Notification::make()->title('Settled '.Number::format($settled).' '.Str::plural('row', $settled))->success()->send();
                $this->focus('rows', true);
            });
    }

    /** Sets one field to one value on every row ticked, after showing how many it changes. */
    public function setFieldAction(): Action
    {
        $rows = fn (int $count) => Number::format($count).' '.Str::plural('row', $count);

        return Action::make('setField')->label('Set a field')->size('sm')
            ->disabled(fn () => $this->ticked === [])
            ->modalHeading(fn () => 'Set a field on '.$rows(count($this->ticked)))
            ->modalDescription('Each row takes the value as if you typed it there, and is checked again. Reset row brings back what the file gave. Nothing is written to records until the import is completed.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Set the value')
            ->schema([
                Select::make('field')->label('Field')->required()->live()->placeholder('Pick a field')->options(fn () => $this->settableFields()),
                Group::make()->schema(fn (Get $get) => $this->valueField((string) $get('field'))),
                Text::make(fn (Get $get) => $this->settingChanges((string) $get('field'), blank($get('field')) ? null : $get('values.'.$get('field'))))
                    ->extraAttributes(['role' => 'status']),
            ])
            ->action(function (array $data, Action $action) use ($rows) {
                set_time_limit(0);
                $field = $data['field'];
                try {
                    $changed = app(ReviewImportRow::class)->editAll(auth()->user(), $this->batch(), $this->ticked, $field, Arr::get($data, "values.{$field}"));
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(["mountedActions.0.data.values.{$field}" => collect($e->errors())->flatten()->all()]);
                } catch (AuthorizationException|Conflict $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                if ($changed === 0) {
                    Notification::make()->title('Every row ticked has this value already')->warning()->send();
                    $action->halt();
                }
                $this->awaiting = null;
                $this->ticked = [];
                Notification::make()->title($this->settableFields()[$field].' set on '.$rows($changed))->success()->send();
                $this->focus('tick-page', true);
            });
    }

    /** @return array<string, string> the fields one value can be set for on many rows, by label */
    private function settableFields(): array
    {
        return RecordTypes::settable(auth()->user(), $this->batch()->record_type);
    }

    /**
     * The input of the value to set for a field: a list when the field has one to pick from.
     *
     * @return list<Select|TextInput>
     */
    private function valueField(string $field): array
    {
        $label = $this->settableFields()[$field] ?? null;
        if ($label === null) {
            return [];
        }
        $type = $this->batch()->record_type;
        $options = RecordTypes::options(auth()->user(), $type, $field);

        return [$options !== null
            ? Select::make("values.{$field}")->label("Value for {$label}")->required()->live()->placeholder('Pick a value')->options($options)
            : TextInput::make("values.{$field}")->label("Value for {$label}")->required()->live(debounce: 500)->type(RecordTypes::isDate($type, $field) ? 'date' : 'text')];
    }

    /** What setting the value changes, in words: how many of the rows ticked, or why none. */
    private function settingChanges(string $field, ?string $value): string
    {
        if ($field === '' || blank($value)) {
            return 'Pick a field and a value to see how many rows change.';
        }
        try {
            $changed = ReviewImportRow::changedBy($this->batch(), $this->ticked, $field, $value, auth()->user());
        } catch (ValidationException $e) {
            return 'No row changes: '.collect($e->errors())->flatten()->first();
        }
        $ticked = count($this->ticked);

        return match (true) {
            $changed === 0 => 'No row changes: every row ticked has this value already.',
            $changed < $ticked => 'This changes '.Number::format($changed).' of the '.Number::format($ticked).' rows ticked. The rest have this value already.',
            $ticked === 1 => 'This changes the row ticked.',
            default => 'This changes all '.Number::format($ticked).' rows ticked.',
        };
    }

    /** How many rows a choice for all settles, counted once per request. */
    private function awaiting(): int
    {
        return $this->awaiting ??= ReviewImportRow::awaitingChoice($this->batch())->count();
    }

    /** Discards the import, after confirming: its rows and every edit and decision on them are deleted. */
    public function discardAction(): Action
    {
        return Action::make('discard')->label('Discard import')->color('danger')->outlined()
            ->visible(fn () => $this->batch()->state === 'done')
            ->requiresConfirmation()
            ->modalHeading('Discard this import?')
            ->modalDescription(fn () => ! $this->batch()->wroteRecords()
                ? 'This deletes every row of the import with the edits and decisions made on it. Nothing from the file is written, and existing records stay as they are.'
                : 'This deletes the rows left in the import with the edits and decisions made on them. The rows already applied stay, with the changes they made to records.')
            ->modalSubmitActionLabel('Discard import')
            ->action(function () {
                try {
                    app(DiscardImport::class)(auth()->user(), $this->batch());
                } catch (AuthorizationException|Conflict $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                $this->open = [];
                Notification::make()->title('Import discarded')->success()->send();
                $this->dispatch('import-focus');
            });
    }

    /**
     * Downloads every row of the import as CSV: its values with the edits made, each secret value as Hidden, how it
     * stands (Ready, Conflict, Needs fixing or Skipped) and why it needs fixing. A value a spreadsheet program would read
     * as a formula is written as text.
     */
    public function exportCsv(): StreamedResponse
    {
        $batch = $this->batch();
        $type = $batch->record_type;
        $rows = ImportRow::query()->where('import_batch_id', $batch->getKey())->orderBy('row')->get();
        $columns = self::columnsOf($batch, $rows);
        $checkboxes = RecordTypes::checkboxes($type);

        return response()->streamDownload(function () use ($rows, $columns, $type, $checkboxes) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', ...array_values($columns), 'Status', 'Reason'], escape: '');
            foreach ($rows as $row) {
                $values = $row->effective();
                $standing = self::standing($row);
                fputcsv($out, [$row->row, ...array_map(fn (string $field) => CsvCell::safe(RecordTypes::shown($type, $field, $values[$field] ?? null, $checkboxes)), array_keys($columns)),
                    match ($standing) {
                        'ready' => 'Ready', 'conflicts' => 'Conflict', 'fixing' => 'Needs fixing', default => 'Skipped'
                    },
                    $standing === 'fixing' ? CsvCell::safe($row->reason) : null], escape: '');
            }
            fclose($out);
        }, Str::slug(RecordTypes::noun($type, true)).'-import.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The fields the import's rows show, by label: those the file's columns go to, and any a row holds a value, an edit
     * or an error for.
     *
     * @param  Collection<int, ImportRow>  $rows
     * @return array<string, string>
     */
    private static function columnsOf(ImportBatch $batch, Collection $rows): array
    {
        $used = array_flip(array_filter($batch->columns ?? []));
        foreach ($rows as $row) {
            // A field the row must have shows even when no column holds it, so it can be typed in.
            $used += array_flip(array_keys([...$row->values, ...$row->edits ?? [], ...$row->errors ?? []]));
        }

        return array_intersect_key(RecordTypes::fields($batch->record_type), $used);
    }

    /** Skips a row, or keeps it again. */
    public function skip(string $row, bool $skipped): void
    {
        $this->review(fn (ReviewImportRow $review, ImportRow $found) => $review->skip(auth()->user(), $found, $skipped), $row);
        if ($skipped) {
            $this->open = array_values(array_diff($this->open, [$row]));
        }
        $this->focus("row-{$row}");
    }

    /** Clears every edit and decision on a row. */
    public function resetRow(string $row): void
    {
        $this->review(fn (ReviewImportRow $review, ImportRow $found) => $review->reset(auth()->user(), $found), $row);
        $this->focus("row-{$row}");
    }

    /**
     * Finds the row of the import by its public id and saves a change to it, telling the person when it is refused.
     *
     * @param  callable(ReviewImportRow, ImportRow, ImportBatch): mixed  $change
     */
    private function review(callable $change, string $row): void
    {
        $batch = $this->batch();
        $found = ImportRow::query()->where('import_batch_id', $batch->getKey())->where('public_id', $row)->first();
        if ($found === null) {
            Notification::make()->title('This import was already completed or discarded.')->danger()->send();

            return;
        }
        $this->awaiting = null;
        try {
            $change(app(ReviewImportRow::class), $found, $batch);
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        } catch (AuthorizationException|Conflict $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** The import under review, a spreadsheet's in the client in view, for someone who may import its record type. */
    private function batch(): ImportBatch
    {
        $batch = ImportBatch::query()->where('source', 'spreadsheet')->where('public_id', $this->batchId)->firstOrFail();
        abort_unless(auth()->user()->can('imports.run') && RecordTypes::viewable(auth()->user(), $batch->record_type), 403);

        return $batch;
    }

    /**
     * How a row stands: skipped, needing fixing, a conflict (a record to pick, a repeated key or record, or a field
     * both sides hold with no choice made) or ready.
     */
    public static function standing(ImportRow $row): string
    {
        return ReviewImportRow::standing($row);
    }

    /** Whether the row matches several records and neither one is picked nor the row created as new. */
    public static function needsPick(ImportRow $row): bool
    {
        return ReviewImportRow::needsPick($row);
    }

    /** @return list<string> the tabs the row is listed under */
    private static function tabsOf(ImportRow $row): array
    {
        $standing = self::standing($row);
        $changed = ($row->edits ?? []) !== [] || $row->choices !== null || $row->skipped || $row->picked_id !== null || $row->as_new;

        return array_keys(array_filter(['all' => true, 'ready' => $standing === 'ready', 'conflicts' => $standing === 'conflicts', 'fixing' => $standing === 'fixing',
            'changed' => $changed, 'proposed' => ! $row->skipped && ($row->proposed ?? []) !== [], 'skipped' => $row->skipped]));
    }

    /**
     * The rows whose values or edits hold the search, secret values aside, or whose row number it is.
     *
     * @param  Builder<ImportRow>  $query
     * @return Builder<ImportRow>
     */
    private function searched(Builder $query, string $recordType): Builder
    {
        $search = trim($this->search);
        if ($search === '') {
            return $query;
        }
        $secret = RecordTypes::get($recordType)['secret'] ?? [];
        $open = fn (string $column) => $secret === [] ? $column : "JSON_REMOVE({$column}, ".implode(', ', array_map(fn (string $field) => "'$.{$field}'", $secret)).')';
        $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';

        return $query->where(fn (Builder $query) => $query
            ->whereRaw("JSON_SEARCH(LOWER({$open('`values`')}), 'one', ?) IS NOT NULL", [$like])
            ->orWhereRaw("JSON_SEARCH(LOWER({$open('`edits`')}), 'one', ?) IS NOT NULL", [$like])
            ->when(ctype_digit($search), fn (Builder $query) => $query->orWhere('row', (int) $search)));
    }

    /**
     * The other rows sharing the row's name, when neither carries a value for any of the record type's keys.
     *
     * @param  array<int, ImportRow>  $byLine
     * @param  list<string>  $keys  the record type's keys
     * @return list<int>
     */
    private static function sameName(ImportRow $row, array $byLine, array $keys): array
    {
        $keyless = fn (ImportRow $row) => array_intersect_key($row->effective(), array_flip($keys)) === [];
        if (! $keyless($row)) {
            return [];
        }

        return array_values(array_filter($row->flags['shared_name'] ?? [], fn (int $line) => isset($byLine[$line]) && $keyless($byLine[$line])));
    }

    /**
     * The rows the row repeats, each with the fields that hold the same value in both (any letter case), none when they
     * claim the same record instead.
     *
     * @param  array<int, ImportRow>  $byLine
     * @param  list<string>  $keys
     * @return list<array{row: ImportRow, fields: list<string>}>
     */
    private static function peers(ImportRow $row, array $byLine, array $keys): array
    {
        $values = $row->effective();
        $peers = [];
        foreach ($row->flags['repeated'] ?? [] as $line) {
            if (! isset($byLine[$line])) {
                continue;
            }
            $other = $byLine[$line]->effective();
            $fields = array_values(array_filter($keys, fn (string $key) => isset($values[$key], $other[$key]) && mb_strtolower($values[$key]) === mb_strtolower($other[$key])));
            $peers[] = ['row' => $byLine[$line], 'fields' => $fields];
        }

        return $peers;
    }

    /** Opens every matched or repeated row on the page shown, or closes them when every one is open. */
    public function expandAll(): void
    {
        $expandable = $this->sheet($this->batch())['expandable'];
        $this->open = array_values(array_diff($expandable, $this->open)) === []
            ? array_values(array_diff($this->open, $expandable))
            : array_values(array_unique([...$this->open, ...$expandable]));
    }

    /**
     * The import's rows, each tab's count, the rows of the tab and search in view, the page of them shown, and the
     * public ids of those on it a person can open to compare (matched or repeated, not skipped).
     *
     * @return array{rows: Collection<int, ImportRow>, tabs: array<string, int>, filtered: Collection<int, ImportRow>, pages: int, visible: Collection<int, ImportRow>, expandable: list<string>}
     */
    private function sheet(ImportBatch $batch): array
    {
        $rows = ImportRow::query()->where('import_batch_id', $batch->getKey())->orderBy('row')->get();
        $tabs = array_fill_keys(array_keys(self::TABS), 0);
        $listed = [];
        foreach ($rows as $row) {
            foreach (self::tabsOf($row) as $tab) {
                $tabs[$tab]++;
                if ($tab === $this->tab) {
                    $listed[$row->getKey()] = true;
                }
            }
        }
        $found = $this->search === '' ? null : array_flip($this->searched(ImportRow::query()->where('import_batch_id', $batch->getKey()), $batch->record_type)->pluck('id')->all());
        $filtered = $rows->filter(fn (ImportRow $row) => isset($listed[$row->getKey()]) && ($found === null || isset($found[$row->getKey()])))->values();
        $pages = max(1, (int) ceil($filtered->count() / $this->perPage));
        $this->page = max(1, min($this->page, $pages));
        $visible = $filtered->slice(($this->page - 1) * $this->perPage, $this->perPage)->values();
        $expandable = $visible->filter(fn (ImportRow $row) => ! $row->skipped && (($row->candidates ?? []) !== [] || ($row->flags['repeated'] ?? []) !== []))
            ->pluck('public_id')->values()->all();

        return compact('rows', 'tabs', 'filtered', 'pages', 'visible', 'expandable');
    }

    /**
     * The keys of the type the row and the record hold the same value for, in any letter case or the way the type's values
     * class compares them: what matched them.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $checkboxes
     * @return list<string>
     */
    private static function matchedOn(string $type, ImportRow $row, Model $record, array $keys, array $checkboxes): array
    {
        $values = $row->effective();

        return array_values(array_filter($keys, function (string $key) use ($type, $record, $values, $checkboxes) {
            if (! isset($values[$key])) {
                return false;
            }
            $current = RecordTypes::current($type, $record, $key, $checkboxes);

            return mb_strtolower($values[$key]) === mb_strtolower((string) $current) || RecordTypes::same($type, $key, $current, $values[$key]);
        }));
    }

    public function render(): View
    {
        $batch = $this->batch();
        $type = $batch->record_type;
        ['rows' => $rows, 'tabs' => $tabs, 'filtered' => $filtered, 'pages' => $pages, 'visible' => $visible, 'expandable' => $expandable] = $this->sheet($batch);
        // A row skipped since it was ticked, by anyone, is ticked no more.
        $this->ticked = array_values(array_intersect($this->ticked, self::tickable($rows)));
        $onPage = self::tickable($visible);
        $this->pageTicked = $onPage !== [] && array_diff($onPage, $this->ticked) === [];
        $byLine = $rows->keyBy('row')->all();
        $typeKeys = RecordTypes::get($type)['keys'];
        $keys = $batch->match_on === null ? $typeKeys : [$batch->match_on];

        $fields = RecordTypes::fields($type);
        $columns = self::columnsOf($batch, $rows);

        $opened = $visible->filter(fn (ImportRow $row) => in_array($row->public_id, $this->open, true) && ! $row->skipped);
        $ids = $opened->flatMap(fn (ImportRow $row) => [$row->record_id, ...$row->candidates ?? []])->filter()->unique()->values()->all();
        $records = $ids === [] ? [] : RecordWriters::MODELS[$type]::query()->whereKey($ids)->get()->keyBy(fn (Model $record) => $record->getKey())->all();
        $checkboxes = RecordTypes::checkboxes($type);
        $employees = EmployeeCells::of($type, auth()->user());
        $matchKeys = array_values(array_unique([...$typeKeys, ...$keys]));

        return view('livewire.imports.review-import', [
            'batch' => $batch,
            'awaiting' => $this->awaiting(),
            'records' => RecordTypes::noun($type, true),
            'tabs' => $tabs,
            'total' => $filtered->count(),
            'pages' => $pages,
            'visible' => $visible,
            'expandable' => $expandable,
            'onPage' => $onPage,
            'tickable' => count(self::tickable($filtered)),
            'tickedElsewhere' => count(array_diff($this->ticked, $onPage)),
            'allOpen' => $expandable !== [] && array_diff($expandable, $this->open) === [],
            'columns' => $columns,
            'labelsOf' => fn (array $list) => Arr::join(array_map(fn (string $field) => $fields[$field] ?? $field, $list), ', ', ' and '),
            'standing' => fn (ImportRow $row) => self::standing($row),
            'sameName' => fn (ImportRow $row) => self::sameName($row, $byLine, $typeKeys),
            'shown' => fn (string $field, ?string $value) => $employees->name($field, $value) ?? RecordTypes::shown($type, $field, $value, $checkboxes),
            'unmatched' => fn (ImportRow $row) => $employees->unmatched($row->effective()),
            'employeeNamed' => fn (string $field, ?string $value) => $employees->name($field, $value),
            'secret' => fn (string $field) => RecordTypes::isSecret($type, $field),
            'effective' => fn (ImportRow $row) => RecordTypes::open($type, $row->effective()),
            'current' => fn (?Model $record, string $field) => $record === null ? null : RecordTypes::current($type, $record, $field, $checkboxes),
            'same' => fn (string $field, string $current, string $imported) => $employees->keeps($field, $current, $imported) || RecordTypes::same($type, $field, $current, $imported),
            'canCopy' => fn (string $field, string $current) => $employees->cell($field, $current) !== null && RecordTypes::copyable($type, $field, $current),
            'matchedOn' => fn (ImportRow $row, Model $record) => self::matchedOn($type, $row, $record, $matchKeys, $checkboxes),
            'recordOf' => fn (?int $id) => $id === null ? null : ($records[$id] ?? null),
            // The records listed to pick from, by their place among the row's matches: several, or the ones a row created as new set aside.
            'candidatesOf' => fn (ImportRow $row) => ($row->candidates ?? []) !== [] && (count($row->candidates) > 1 || $row->as_new)
                ? array_filter(array_map(fn (int $id) => $records[$id] ?? null, $row->candidates)) : [],
            'matchLabel' => function (ImportRow $row, Model $candidate, int $place) use ($type, $matchKeys, $checkboxes, $fields) {
                $matched = self::matchedOn($type, $row, $candidate, $matchKeys, $checkboxes);

                return $matched === [] ? 'Match '.($place + 1) : Str::ucfirst(RecordTypes::midSentence(Arr::join(array_map(fn (string $field) => $fields[$field] ?? $field, $matched), ', ', ' and '))).' match';
            },
            'isOpen' => fn (ImportRow $row) => $opened->contains(fn (ImportRow $other) => $other->is($row)),
            'needsPick' => fn (ImportRow $row) => self::needsPick($row),
            'peers' => fn (ImportRow $row) => self::peers($row, $byLine, $keys),
            'undecided' => fn (ImportRow $row) => ReviewImportRow::undecided($row),
            // A row refused when the import was completed, for a reason no field of it is marked for.
            'refusedAsIs' => fn (ImportRow $row) => $row->status === 'invalid' && ($row->errors ?? []) === []
                && in_array((int) $row->row, array_map(intval(...), array_column($batch->results['refused'] ?? [], 'row')), true),
        ]);
    }
}

<?php

namespace App\Livewire\Imports;

use App\Filament\Action;
use App\Imports\CompleteImport;
use App\Imports\EmployeeCells;
use App\Imports\RecordTypes;
use App\Imports\ReviewImportRow;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * What completing a spreadsheet import will do, before it does it: how many records it creates, updates and leaves
 * unchanged, the rows skipped and those still to review, the list values it adds, and each row with the fields it
 * changes, old beside new. Complete is offered only once no row waits for a decision or a fix; while it runs the page
 * follows it, and afterwards it reports what was applied and each row refused with why. Needs imports.run and the
 * permission to see the record type, in one client. Nothing is written until Complete.
 */
#[Layout('layouts::tenant')]
#[Title('Review changes')]
class ReviewChanges extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** The rows listed in each section, the rest counted. */
    public const SHOWN = 100;

    /** The public id of the import. */
    #[Locked]
    public string $batchId = '';

    public function mount(ImportBatch $batch): void
    {
        $this->batchId = $batch->public_id;
        $this->batch();
    }

    /** Completes the import after confirming what it writes. */
    public function completeAction(): Action
    {
        return Action::make('complete')->label('Complete import')
            ->color(fn () => CompleteImport::pending($this->batch()) === null ? 'primary' : 'gray')
            ->visible(fn () => in_array($this->batch()->state, ['done', 'completing'], true))
            ->disabled(fn () => $this->batch()->state !== 'done' || ! $this->rowsLeft() || CompleteImport::pending($this->batch()) !== null)
            ->requiresConfirmation()
            ->modalHeading('Complete the import?')
            ->modalDescription(function () {
                $counts = $this->plans()['counts'];

                return 'This adds '.Number::format($counts['new']).' '.Str::plural('record', $counts['new']).' and updates '.Number::format($counts['update'])
                    .', with the same checks as typing them. A row that is refused stays here with why, and the rest still apply.';
            })
            ->modalSubmitActionLabel('Complete import')
            ->action(function () {
                try {
                    app(CompleteImport::class)(auth()->user(), $this->batch());
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                } catch (AuthorizationException|Conflict $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                IncomingUpdates::undismiss($this->batchId);
                Notification::make()->title('Completing the import')->success()->send();
                $this->dispatch('import-focus');
            });
    }

    /** Whether the import still keeps any row. */
    private function rowsLeft(): bool
    {
        return ImportRow::query()->where('import_batch_id', $this->batch()->getKey())->exists();
    }

    /** The import, a spreadsheet's in the client in view, for someone who may import its record type. */
    private function batch(): ImportBatch
    {
        $batch = ImportBatch::query()->where('source', 'spreadsheet')->where('public_id', $this->batchId)->firstOrFail();
        abort_unless(auth()->user()->can('imports.run') && RecordTypes::viewable(auth()->user(), $batch->record_type), 403);

        return $batch;
    }

    /**
     * What completing does with each row, the count of each, and the list values it adds.
     *
     * @return array{rows: list<array{row: ImportRow, action: string, fields: array<string, array{old: ?string, new: ?string}>, decided: bool}>, counts: array<string, int>, proposed: list<string>}
     */
    private function plans(): array
    {
        $batch = $this->batch();
        $type = $batch->record_type;
        $counts = ['new' => 0, 'update' => 0, 'unchanged' => 0, 'skipped' => 0, 'review' => 0];
        $plans = [];
        $proposed = [];
        $rows = ImportRow::query()->where('import_batch_id', $batch->getKey())->orderBy('row')->get();
        foreach ($rows as $row) {
            $standing = ReviewImportRow::standing($row);
            $fields = ReviewImportRow::toWrite($row);
            $action = match (true) {
                $standing === 'skipped' => 'skipped',
                $standing !== 'ready' => 'review',
                $row->record_id === null => 'new',
                $fields === [] => 'unchanged',
                default => 'update',
            };
            $counts[$action]++;
            if ($action !== 'skipped') {
                foreach (ReviewImportRow::proposed($row, $type) as [$list, $name]) {
                    $proposed[$list.mb_strtolower($name)] ??= Str::ucfirst(RecordTypes::noun($list)).": {$name}";
                }
            }
            $decided = ($row->edits ?? []) !== [] || $row->choices !== null || $row->skipped || $row->picked_id !== null || $row->as_new;
            $plans[] = ['row' => $row, 'action' => $action, 'fields' => $fields, 'decided' => $decided];
        }

        return ['rows' => $plans, 'counts' => $counts, 'proposed' => array_values($proposed)];
    }

    /**
     * What a row to review waits for, in words: its reason when it needs fixing, the rows it repeats, a record to pick
     * among its matches, or the fields to decide.
     *
     * @param  array<string, string>  $fields  the record type's field labels
     */
    private static function waitsFor(ImportRow $row, array $fields): string
    {
        $repeated = $row->flags['repeated'] ?? [];

        return match (true) {
            $row->status === 'invalid' => (string) $row->reason,
            $repeated !== [] => 'Duplicate of '.(count($repeated) === 1 ? 'row ' : 'rows ').Arr::join($repeated, ', ', ' and '),
            ReviewImportRow::needsPick($row) => 'Pick one of the '.count($row->candidates ?? []).' records it matches, or create it as new',
            default => 'Decide '.Arr::join(array_map(fn (string $field) => $fields[$field] ?? $field, ReviewImportRow::undecided($row)), ', ', ' and '),
        };
    }

    public function render(): View
    {
        $batch = $this->batch();
        $type = $batch->record_type;
        ['rows' => $plans, 'counts' => $counts, 'proposed' => $proposed] = $this->plans();
        $fields = RecordTypes::fields($type);
        $keys = RecordTypes::get($type)['keys'];
        $checkboxes = RecordTypes::checkboxes($type);
        $employees = EmployeeCells::of($type, auth()->user());
        $sections = array_filter([
            'Your edits and decisions' => array_filter($plans, fn (array $plan) => $plan['decided']),
            'Still to review' => array_filter($plans, fn (array $plan) => ! $plan['decided'] && $plan['action'] === 'review'),
            'Other updates' => array_filter($plans, fn (array $plan) => ! $plan['decided'] && $plan['action'] === 'update'),
            'Other new '.RecordTypes::noun($type, true) => array_filter($plans, fn (array $plan) => ! $plan['decided'] && $plan['action'] === 'new'),
        ]);

        return view('livewire.imports.review-changes', [
            'batch' => $batch,
            'records' => RecordTypes::noun($type, true),
            'counts' => $counts,
            'proposed' => $proposed,
            'sections' => $sections,
            'pending' => CompleteImport::pending($batch),
            'firstPending' => $counts['review'] === 0 ? null : (collect($plans)->first(fn (array $plan) => $plan['action'] === 'review')['row']->status === 'invalid' ? 'fixing' : 'conflicts'),
            'label' => fn (string $field) => $fields[$field] ?? $field,
            'waitsFor' => fn (ImportRow $row) => self::waitsFor($row, $fields),
            'title' => function (ImportRow $row) use ($type, $keys) {
                $values = $row->effective();
                foreach (['name', ...$keys] as $field) {
                    if (isset($values[$field]) && ! RecordTypes::isSecret($type, $field)) {
                        return $values[$field];
                    }
                }

                return 'Row '.$row->row;
            },
            'shown' => fn (string $field, ?string $value) => $employees->name($field, $value) ?? RecordTypes::shown($type, $field, $value, $checkboxes),
            'unmatched' => fn (ImportRow $row) => $employees->unmatched($row->effective()),
            'summary' => function (ImportRow $row) use ($type, $checkboxes, $employees) {
                $values = array_diff_key($row->effective(), ['name' => true], $employees->unmatched($row->effective()));

                return implode(' · ', array_map(fn (string $field) => $employees->name($field, $values[$field]) ?? RecordTypes::shown($type, $field, $values[$field], $checkboxes), array_keys($values)));
            },
        ]);
    }
}

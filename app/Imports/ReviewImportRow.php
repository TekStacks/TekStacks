<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\IncomingUpdate;
use App\Models\User;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves the edits and decisions on a row a spreadsheet import keeps for review: a value typed for a field, on
 * one row or on many, a choice between the existing and the imported value (for one field, the row, or every row still undecided), a skip, the
 * record picked among several it matches or the choice to create it as new, and a reset of them all. A typed value or a
 * pick reads the row again, as the file's row would read with it, and the flags of the import's rows follow the values
 * and records they now hold, a skipped row left out. Nothing is written to records. Each needs imports.run and the
 * permission to see the record type, acts only on a row its import still keeps, writes nothing when nothing changes, and
 * is logged on the row; a refusal writes nothing and is not logged. A secret value is kept encrypted and logged as
 * Hidden.
 *
 * @api
 */
final class ReviewImportRow
{
    /** The choices between the record's value and the file's. */
    private const CHOICES = ['existing', 'imported'];

    /**
     * Saves the value typed for a field, dropping the choice made for it: blank clears the field, and the file's own value
     * drops the edit.
     *
     * @throws AuthorizationException
     * @throws ValidationException when the record type has no such field
     * @throws Conflict when the import no longer keeps the row
     */
    public function edit(User $user, ImportRow $row, string $field, ?string $value): ImportRow
    {
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($user, $field, $value) {
            $type = $batch->record_type;
            if (! array_key_exists($field, RecordTypes::fields($type))) {
                throw ValidationException::withMessages(['field' => Str::ucfirst(RecordTypes::noun($type, true))." have no field {$field}."]);
            }
            $value = trim((string) $value);
            $value = $value === '' ? null : (in_array($field, RecordTypes::checkboxes($type), true) ? Intake::checkbox($value) : $value);
            $this->type($user, $row, $batch, $field, $value);

            return ['edited', ['field' => $field, 'value' => $value !== null && RecordTypes::isSecret($type, $field) ? 'Hidden' : $value]];
        });
    }

    /**
     * Saves one value for a field on many rows of the import, as if it were typed on each, each logged on its row. A row
     * skipped, or that carries the value already, is left as it is. A refused value changes no row.
     *
     * @param  list<string>  $rows  the public ids of the rows
     * @return int the rows it changed
     *
     * @throws AuthorizationException
     * @throws ValidationException when the field cannot be set on many rows, or the value is blank or does not fit it
     * @throws Conflict when the import no longer keeps the rows
     */
    public function editAll(User $user, ImportBatch $batch, array $rows, string $field, ?string $value): int
    {
        self::authorize($user, $batch);
        $value = self::fitting($user, $batch->record_type, $field, $value);

        return RecordTypes::holdingFields(fn () => DB::transaction(function () use ($user, $batch, $rows, $field, $value) {
            $found = self::among($batch, $rows)->orderBy('row')->lockForUpdate()->get();
            if ($found->isEmpty()) {
                throw new Conflict('This import was already completed or discarded.');
            }
            $changed = $found->filter(fn (ImportRow $row) => self::takes($row, $field, $value));
            foreach ($changed as $row) {
                $this->type($user, $row, $batch, $field, $value);
                $row->stale = false;
                self::keepSealed($row, $batch->record_type);
                $row->save();
            }
            if ($changed->isNotEmpty()) {
                Audit::recordMany('import_row', 'edited', $changed, ['field' => $field, 'value' => $value]);
                StageRows::reflag($batch);
            }

            return $changed->count();
        }));
    }

    /**
     * How many of the rows setting the value for the field changes.
     *
     * @param  list<string>  $rows  the public ids of the rows
     * @param  ?User  $user  who sets the value, or null for the system
     *
     * @throws ValidationException when the field cannot be set on many rows, or the value is blank or does not fit it
     */
    public static function changedBy(ImportBatch $batch, array $rows, string $field, ?string $value, ?User $user = null): int
    {
        $value = self::fitting($user, $batch->record_type, $field, $value);

        return self::among($batch, $rows)->get()->filter(fn (ImportRow $row) => self::takes($row, $field, $value))->count();
    }

    /**
     * Saves a choice between the record's value and the file's for one field, or for every field where both hold a
     * different value.
     *
     * @param  'existing'|'imported'|string  $choice
     *
     * @throws AuthorizationException
     * @throws ValidationException when the choice is neither, or there is nothing to choose for the field or the row
     * @throws Conflict when the import no longer keeps the row
     */
    public function choose(User $user, ImportRow $row, string $choice, ?string $field = null): ImportRow
    {
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($user, $choice, $field) {
            if (! in_array($choice, self::CHOICES, true)) {
                throw ValidationException::withMessages(['choice' => 'Choose the existing or the imported value.']);
            }
            $both = self::bothHeld($row);
            $fields = $field === null ? $both : array_intersect([$field], $both);
            if ($fields === []) {
                throw ValidationException::withMessages(['choice' => 'There is no existing and imported value to choose between.']);
            }
            self::settle($user, $row, $batch, $fields, $choice);

            return ['chose', ['choice' => $choice, 'fields' => array_values($fields)]];
        });
    }

    /**
     * Saves one choice for every field still undecided on each row awaitingChoice() gives, each logged on its row.
     *
     * @param  'existing'|'imported'|string  $choice
     * @return int the rows it settled
     *
     * @throws AuthorizationException
     * @throws ValidationException when the choice is neither
     */
    public function chooseAll(User $user, ImportBatch $batch, string $choice): int
    {
        self::authorize($user, $batch);
        if (! in_array($choice, self::CHOICES, true)) {
            throw ValidationException::withMessages(['choice' => 'Choose the existing or the imported value.']);
        }
        $settled = 0;
        foreach (self::awaitingChoice($batch) as $row) {
            $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($user, $choice, &$settled) {
                $fields = self::undecided($row);
                if ($fields !== []) {
                    self::settle($user, $row, $batch, $fields, $choice);
                    $settled++;
                }

                return ['chose', ['choice' => $choice, 'fields' => $fields]];
            });
        }

        return $settled;
    }

    /**
     * The rows of the import a choice for all settles: kept, changing one record no other row repeats and that has not
     * changed since the file was read, with a field the record and the file hold different values for and no choice made.
     *
     * @return Collection<int, ImportRow>
     */
    public static function awaitingChoice(ImportBatch $batch): Collection
    {
        return ImportRow::query()->where('import_batch_id', $batch->getKey())->where('skipped', false)->where('stale', false)->whereNotNull('record_id')->orderBy('row')->get()
            ->filter(fn (ImportRow $row) => ($row->flags['repeated'] ?? []) === [] && self::undecided($row) !== [])->values();
    }

    /**
     * How a row stands: skipped, needing fixing, a conflict (a record to pick, a repeated key or record, or a field
     * both sides hold with no choice made) or ready. A row whose record changed after the file was read has its choices
     * dropped, so it is a conflict again when anything is left to decide.
     *
     * @return 'skipped'|'fixing'|'conflicts'|'ready'
     */
    public static function standing(ImportRow $row): string
    {
        return match (true) {
            $row->skipped => 'skipped',
            $row->status === 'invalid' => 'fixing',
            self::needsPick($row) || ($row->flags['repeated'] ?? []) !== [] || self::undecided($row) !== [] => 'conflicts',
            default => 'ready',
        };
    }

    /**
     * The fields where the record's value is kept.
     *
     * @return list<string>
     */
    public static function kept(ImportRow $row): array
    {
        return array_keys(array_filter($row->choices ?? [], fn (string $choice) => $choice === 'existing'));
    }

    /**
     * The changes completing the row writes: every field that differs, less those where the record's value is kept.
     *
     * @return array<string, array{old: ?string, new: ?string}>
     */
    public static function toWrite(ImportRow $row): array
    {
        return array_diff_key($row->changes ?? [], array_flip(self::kept($row)));
    }

    /**
     * The list values the row adds: those it names that the company lacks, less one named only in a field where the
     * record's value is kept.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function proposed(ImportRow $row, string $type): array
    {
        $values = RecordTypes::get($type)['values'] ?? null;
        if (self::kept($row) === [] || $values === null || ! defined($values.'::LISTS')) {
            return $row->proposed ?? [];
        }
        $written = self::toWrite($row);
        $named = [];
        foreach ($values::LISTS as $field => [$list]) {
            if (isset($written[$field]['new'])) {
                $named[$list][mb_strtolower($written[$field]['new'])] = true;
            }
        }

        return array_values(array_filter($row->proposed ?? [], fn (array $value) => isset($named[$value[0]][mb_strtolower($value[1])])));
    }

    /** Whether the row matches several records and neither one is picked nor the row created as new. */
    public static function needsPick(ImportRow $row): bool
    {
        return $row->status === 'conflict' && $row->record_id === null && ! $row->as_new;
    }

    /**
     * The fields where the record and the file hold different values and no choice is made yet.
     *
     * @return list<string>
     */
    public static function undecided(ImportRow $row): array
    {
        return array_values(array_diff(self::bothHeld($row), array_keys($row->choices ?? [])));
    }

    /**
     * The fields where the record and the file both hold a value, which differ.
     *
     * @return list<string>
     */
    public static function bothHeld(ImportRow $row): array
    {
        return array_keys(array_filter($row->changes ?? [], fn (array $change) => $change['old'] !== null && $change['new'] !== null));
    }

    /**
     * Skips the row, or keeps it again.
     *
     * @throws AuthorizationException
     * @throws Conflict when the import no longer keeps the row
     */
    public function skip(User $user, ImportRow $row, bool $skipped = true): ImportRow
    {
        return $this->write($user, $row, function (ImportRow $row) use ($skipped) {
            $row->skipped = $skipped;

            return [$skipped ? 'skipped' : 'unskipped', []];
        });
    }

    /**
     * Picks the record the row changes among those it matches, or null to create it as new, and drops the choices
     * made against the record before.
     *
     * @throws AuthorizationException
     * @throws ValidationException when the record is not one the row matches, or the row matches none
     * @throws Conflict when the import no longer keeps the row
     */
    public function pick(User $user, ImportRow $row, ?Model $record): ImportRow
    {
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($user, $record) {
            $matched = $row->candidates ?? [];
            if ($matched === [] || ($record !== null && ! (is_a($record, RecordWriters::MODELS[$batch->record_type]) && in_array($record->getKey(), $matched, true)))) {
                throw ValidationException::withMessages(['record' => 'Pick one of the records this row matches.']);
            }
            $row->picked_id = $record?->getKey();
            $row->as_new = $record === null;
            $row->choices = null;
            $this->reread($user, $row, $batch);

            return ['picked', ['record' => $record?->getRouteKey()]];
        });
    }

    /**
     * Clears every edit and decision on the row, so it reads as the file's row.
     *
     * @throws AuthorizationException
     * @throws Conflict when the import no longer keeps the row
     */
    public function reset(User $user, ImportRow $row): ImportRow
    {
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($user) {
            $row->forceFill(['edits' => null, 'choices' => null, 'skipped' => false, 'picked_id' => null, 'as_new' => false]);
            $this->reread($user, $row, $batch);

            return ['reset', []];
        });
    }

    /** Refuses anyone who may not import, or not see the import's record type. */
    private static function authorize(User $user, ImportBatch $batch): void
    {
        Authorize::to($user, 'imports.run');
        if (! RecordTypes::viewable($user, $batch->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }

    /**
     * The rows of the import with the public ids.
     *
     * @param  list<string>  $rows
     * @return Builder<ImportRow>
     */
    private static function among(ImportBatch $batch, array $rows): Builder
    {
        return ImportRow::query()->where('import_batch_id', $batch->getKey())->whereIn('public_id', $rows);
    }

    /** Whether setting the value for the field changes the row: it is kept, and carries another value or keeps the record's. */
    private static function takes(ImportRow $row, string $field, string $value): bool
    {
        return ! $row->skipped && (($row->effective()[$field] ?? null) !== $value || ($row->choices[$field] ?? null) === 'existing');
    }

    /**
     * The value for a field as a row carries it.
     *
     * @throws ValidationException when the field cannot be set on many rows, or the value is blank or does not fit it
     */
    private static function fitting(?User $user, string $type, string $field, ?string $value): string
    {
        if (! RecordTypes::takesDefault($type, $field)) {
            $label = RecordTypes::fields($type)[$field] ?? null;
            throw ValidationException::withMessages(['value' => $label === null ? 'Pick a field from the list.' : "{$label} cannot be set on many rows: each record has its own."]);
        }
        try {
            $values = ImportSpreadsheet::defaults($user, $type, [], [$field => $value]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['value' => collect($e->errors())->flatten()->first()]);
        }

        return $values[$field] ?? throw ValidationException::withMessages(['value' => 'Give a value to set.']);
    }

    /** Puts the value typed for a field on the row, or drops its edit when the file gives that value, and reads the row again. */
    private function type(User $user, ImportRow $row, ImportBatch $batch, string $field, ?string $value): void
    {
        $type = $batch->record_type;
        $edits = RecordTypes::open($type, $row->edits ?? []);
        $imported = RecordTypes::open($type, $row->values)[$field] ?? null;
        if ($value === $imported) {
            unset($edits[$field]);
        } else {
            $edits[$field] = $value;
        }
        $row->edits = $edits === [] ? ($row->edits === null ? null : []) : StageRows::sealValues($type, $edits);
        if ($row->choices !== null) {
            $choices = array_diff_key($row->choices, [$field => true]);
            $row->choices = $choices === [] ? null : $choices;
        }
        $this->reread($user, $row, $batch);
    }

    /**
     * Checks the person, locks the row the import still keeps, applies the change and saves and logs it when it changed
     * anything.
     *
     * @param  callable(ImportRow, ImportBatch): array{0: string, 1: array<string, mixed>}  $change  the event and properties to log
     */
    private function write(User $user, ImportRow $row, callable $change): ImportRow
    {
        Authorize::to($user, 'imports.run');
        $batch = ImportBatch::query()->whereKey($row->import_batch_id)->first();
        if ($batch === null || ! RecordTypes::viewable($user, $batch->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }

        return DB::transaction(function () use ($row, $batch, $change) {
            $fresh = ImportRow::query()->whereKey($row->getKey())->lockForUpdate()->first() ?? throw new Conflict('This import was already completed or discarded.');
            [$event, $properties] = $change($fresh, $batch);
            $fresh->stale = false;
            self::keepSealed($fresh, $batch->record_type);
            if ($fresh->isDirty()) {
                $reflag = $fresh->isDirty(['values', 'edits', 'record_id', 'skipped']);
                $fresh->save();
                Audit::record('import_row', $event, $fresh, $properties);
                if ($reflag) {
                    StageRows::reflag($batch);
                }
            }

            return $fresh;
        });
    }

    /**
     * Puts back the stored edits and changes when they read the same once opened, since a secret value is sealed anew
     * each time.
     */
    private static function keepSealed(ImportRow $row, string $type): void
    {
        $open = fn (?array $edits) => $edits === null ? null : RecordTypes::open($type, $edits);
        $openChanges = fn (?array $changes) => $changes === null ? null : array_replace($changes, array_map(
            fn (array $change) => array_map(fn (?string $value) => $value === null ? null : Crypt::decryptString($value), $change),
            array_intersect_key($changes, array_flip(RecordTypes::get($type)['secret'] ?? []))));
        if ($row->isDirty('edits') && $open($row->edits) === $open($row->getOriginal('edits'))) {
            $row->edits = $row->getOriginal('edits');
        }
        if ($row->isDirty('changes') && $openChanges($row->changes) === $openChanges($row->getOriginal('changes'))) {
            $row->changes = $row->getOriginal('changes');
        }
    }

    /**
     * The row's values with its edits and the values set for the import, less one the person typed over or cleared: what
     * the row is matched by, whether or not it adds a record.
     *
     * @return array<string, string>
     *
     * @internal
     */
    public static function carried(ImportRow $row, ImportBatch $batch): array
    {
        return $row->effective() + array_diff_key($batch->defaults ?? [], $row->edits ?? []);
    }

    /**
     * How the row reads now for the person, with its edits in the order of the type's fields and its pick, against the
     * records as they are, never matching a record another row of the import created. Its values hold those set for the
     * import only while it adds a record.
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public static function read(User $user, ImportRow $row, ImportBatch $batch): array
    {
        $type = $batch->record_type;
        $defaults = $batch->defaults ?? [];
        $taken = RecordTypes::defaultsFor($type, $defaults, self::carried($row, $batch));
        $values = array_diff_key($row->effective(), array_diff_key($defaults, $row->edits ?? []));
        $values = array_intersect_key(array_replace(RecordTypes::fields($type), $values), $values);
        $created = IncomingUpdate::query()->where('import_batch_id', $batch->getKey())->where('record_type', $type)->where('kind', 'new')
            ->where('state', IncomingUpdate::APPLIED)->pluck('record_id')->map(fn ($id) => (int) $id)->all();

        $read = app(StageRows::class)->evaluate($user, $type, RecordTypes::open($type, $values), $batch->match_on, $row->picked_id, $row->as_new, array_keys($row->edits ?? []), $created, array_diff_key($taken, $row->edits ?? []), $row->choices ?? []);

        return [...$read, 'values' => StageRows::withDefaults(array_diff_key($row->values, $defaults), $taken, $read)];
    }

    /**
     * Sets the choice for the fields. One for the type of equipment marks the row, or clears it, by what the type it then
     * has requires, unless the record changed since the row was read.
     *
     * @param  array<int, string>  $fields
     */
    private static function settle(User $user, ImportRow $row, ImportBatch $batch, array $fields, string $choice): void
    {
        $row->choices = [...$row->choices ?? [], ...array_fill_keys($fields, $choice)];
        if ($batch->record_type !== 'assets' || ! in_array('type', $fields, true)) {
            return;
        }
        $read = self::read($user, $row, $batch);
        if ($read['record_id'] === $row->record_id && $read['changes'] == $row->changes) {
            $row->forceFill(array_intersect_key($read, array_flip(['status', 'reason', 'errors'])));
        }
    }

    /**
     * Reads the row again with its edits, in the order of the type's fields, and its pick, keeping only the choices for
     * fields both sides still hold, and none once the row changes another record. An invalid read keeps the pick, the
     * choice to create as new and the choices, so correcting the value brings them back.
     */
    private function reread(User $user, ImportRow $row, ImportBatch $batch): void
    {
        $read = self::read($user, $row, $batch);
        $record = $row->record_id;
        $wasInvalid = $row->status === 'invalid';
        if ($read['status'] === 'invalid') {
            $row->forceFill(array_diff_key($read, array_flip(['picked_id', 'as_new'])));

            return;
        }
        $row->forceFill($read);
        if ($row->record_id !== $record && ! $wasInvalid) {
            $row->choices = null;
        }
        if ($row->choices !== null) {
            $row->choices = array_intersect_key($row->choices, array_flip(self::bothHeld($row))) ?: null;
        }
    }
}

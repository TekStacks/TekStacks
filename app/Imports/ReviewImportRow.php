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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves the edits and decisions on a row a spreadsheet import keeps for review: a value typed for a field, a choice
 * between the existing and the imported value (for one field, the row, or every row still undecided), a skip, the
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
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($field, $value) {
            $type = $batch->record_type;
            if (! array_key_exists($field, RecordTypes::fields($type))) {
                throw ValidationException::withMessages(['field' => Str::ucfirst(RecordTypes::noun($type, true))." have no field {$field}."]);
            }
            $value = trim((string) $value);
            $value = $value === '' ? null : (in_array($field, RecordTypes::checkboxes($type), true) ? Intake::checkbox($value) : $value);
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
            $this->reread($row, $batch);

            return ['edited', ['field' => $field, 'value' => $value !== null && RecordTypes::isSecret($type, $field) ? 'Hidden' : $value]];
        });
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
        return $this->write($user, $row, function (ImportRow $row) use ($choice, $field) {
            if (! in_array($choice, self::CHOICES, true)) {
                throw ValidationException::withMessages(['choice' => 'Choose the existing or the imported value.']);
            }
            $both = self::bothHeld($row);
            $fields = $field === null ? $both : array_intersect([$field], $both);
            if ($fields === []) {
                throw ValidationException::withMessages(['choice' => 'There is no existing and imported value to choose between.']);
            }
            $row->choices = [...$row->choices ?? [], ...array_fill_keys($fields, $choice)];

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
        Authorize::to($user, 'imports.run');
        if (! RecordTypes::viewable($user, $batch->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
        if (! in_array($choice, self::CHOICES, true)) {
            throw ValidationException::withMessages(['choice' => 'Choose the existing or the imported value.']);
        }
        $settled = 0;
        foreach (self::awaitingChoice($batch) as $row) {
            $this->write($user, $row, function (ImportRow $row) use ($choice, &$settled) {
                $fields = self::undecided($row);
                if ($fields !== []) {
                    $row->choices = [...$row->choices ?? [], ...array_fill_keys($fields, $choice)];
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
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) use ($record) {
            $matched = $row->candidates ?? [];
            if ($matched === [] || ($record !== null && ! (is_a($record, RecordWriters::MODELS[$batch->record_type]) && in_array($record->getKey(), $matched, true)))) {
                throw ValidationException::withMessages(['record' => 'Pick one of the records this row matches.']);
            }
            $row->picked_id = $record?->getKey();
            $row->as_new = $record === null;
            $row->choices = null;
            $this->reread($row, $batch);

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
        return $this->write($user, $row, function (ImportRow $row, ImportBatch $batch) {
            $row->forceFill(['edits' => null, 'choices' => null, 'skipped' => false, 'picked_id' => null, 'as_new' => false]);
            $this->reread($row, $batch);

            return ['reset', []];
        });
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
     * How the row reads now, with its edits in the order of the type's fields and its pick, against the records as they
     * are, never matching a record another row of the import created.
     *
     * @return array<string, mixed>
     *
     * @internal
     */
    public static function read(ImportRow $row, ImportBatch $batch): array
    {
        $type = $batch->record_type;
        $values = array_intersect_key(array_replace(RecordTypes::fields($type), $row->effective()), $row->effective());
        $created = IncomingUpdate::query()->where('import_batch_id', $batch->getKey())->where('record_type', $type)->where('kind', 'new')
            ->where('state', IncomingUpdate::APPLIED)->pluck('record_id')->map(fn ($id) => (int) $id)->all();

        return app(StageRows::class)->evaluate($type, RecordTypes::open($type, $values), $batch->match_on, $row->picked_id, $row->as_new, array_keys($row->edits ?? []), $created);
    }

    /**
     * Reads the row again with its edits, in the order of the type's fields, and its pick, keeping only the choices for
     * fields both sides still hold, and none once the row changes another record. An invalid read keeps the pick, the
     * choice to create as new and the choices, so correcting the value brings them back.
     */
    private function reread(ImportRow $row, ImportBatch $batch): void
    {
        $read = self::read($row, $batch);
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

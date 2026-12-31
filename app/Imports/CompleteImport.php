<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Audit\AuditContext;
use App\Jobs\CompleteSpreadsheetImport;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\IncomingUpdate;
use App\Models\RejectedValue;
use App\Models\SourceLink;
use App\Models\User;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Completes a spreadsheet import under review: queues it, then applies each ready row through its record type's write
 * class as an incoming update from the spreadsheet source, applied at once as the person completing it, after adding
 * the list values the rows name that the company lacks. A row the write class refuses stays with why, as one to fix,
 * and the rest still apply. An Employee cell that names nobody is left out and listed with why. A skipped row, and one with nothing left to write, is dropped; a matched one with nothing
 * to write links its record to the spreadsheet's id for it. The file's value for a field where the record's was kept
 * is remembered, so a later file sending it unchanged does not propose it. A row whose record changed after the file
 * was read is read again against it, its choices dropped, and waits for a decision when one is left to make; no row
 * is matched to a record another row of the import created. Each row
 * applied is logged as the apply logs it, and the batch is logged when it is claimed and once with what completing
 * did. Needs imports.run and the permission to see the record type.
 *
 * @api
 */
final class CompleteImport
{
    /**
     * Queues the import to be completed.
     *
     * @throws AuthorizationException without imports.run or the permission to see the record type
     * @throws ValidationException while a row is undecided or needs fixing
     * @throws Conflict when the import is being completed, or was already completed or discarded
     */
    public function __invoke(User $user, ImportBatch $batch): void
    {
        self::authorize($user, $batch);
        if (($pending = self::pending($batch)) !== null) {
            throw ValidationException::withMessages(['import' => $pending]);
        }
        DB::transaction(function () use ($batch) {
            $fresh = ImportBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();
            if ($fresh?->state !== 'done') {
                throw new Conflict('This import was already completed or discarded.');
            }
            $fresh->forceFill(['state' => 'completing', 'failure' => null])->save();
        });

        CompleteSpreadsheetImport::dispatch($batch->getKey(), $user->getKey());
    }

    /**
     * Applies the ready rows of an import being completed, and records on it what that did. The caller sets the batch's
     * company and client first.
     *
     * @throws AuthorizationException without imports.run or the permission to see the record type
     *
     * @internal
     */
    public function run(User $user, ImportBatch $batch): ImportBatch
    {
        self::authorize($user, $batch);
        $type = $batch->record_type;
        $apply = app(ApplyIncomingUpdate::class);
        $results = ['applied' => 0, 'unchanged' => 0, 'skipped' => 0, 'stale' => 0, 'refused' => []];
        $unlisted = $this->addLists($user, $batch);
        $employees = EmployeeCells::of($type, $user);
        // The rows an earlier run wrote are gone, so what it listed is kept.
        $unmatched = $batch->results['unmatched'] ?? [];

        foreach (ImportRow::query()->where('import_batch_id', $batch->getKey())->lazyById(200) as $row) {
            if ($row->skipped) {
                $row->delete();
                $results['skipped']++;

                continue;
            }
            if (ReviewImportRow::standing($row) !== 'ready') {
                continue;
            }
            if (($refusal = self::unlistedRefusal($row, $type, $unlisted)) !== null) {
                $results['refused'][] = self::refuse($row, $type, $refusal);

                continue;
            }
            $read = ReviewImportRow::read($user, $row, $batch);
            if ($read['status'] === 'invalid') {
                $results['refused'][] = self::refuse($row, $type, ValidationException::withMessages($read['errors'] ?: ['row' => $read['reason']]));

                continue;
            }
            if ($read['record_id'] !== $row->record_id || self::opened($type, $read['changes']) !== self::opened($type, $row->changes)) {
                $row->forceFill([...$read, 'choices' => null, 'stale' => true])->save();
                $results['stale']++;

                continue;
            }
            $kept = ReviewImportRow::kept($row);
            $values = ReviewImportRow::toWrite($row);
            if ($values === []) {
                DB::transaction(function () use ($batch, $row, $kept) {
                    self::remember($batch, $row, $kept);
                    self::link($batch, $row);
                    $row->delete();
                });
                $results['unchanged']++;
                array_push($unmatched, ...self::unmatched($row, $employees));

                continue;
            }

            try {
                DB::transaction(function () use ($user, $batch, $row, $values, $kept, $apply) {
                    $update = (new IncomingUpdate)->forceFill(['import_batch_id' => $batch->getKey(), 'source' => 'spreadsheet', 'row' => $row->row,
                        'record_type' => $batch->record_type, 'kind' => $row->record_id === null ? 'new' : 'changed', 'record_id' => $row->record_id,
                        'source_record_id' => StageRows::sourceIdOf($batch->record_type, $batch->match_on, RecordTypes::open($batch->record_type, ReviewImportRow::carried($row, $batch))),
                        'values' => $values]);
                    $update->save();
                    $apply->applyImported($user, $update);
                    self::remember($batch, $row, $kept);
                    $row->delete();
                });
                $results['applied']++;
                array_push($unmatched, ...self::unmatched($row, $employees));
            } catch (ValidationException|AuthorizationException|Conflict $e) {
                $results['refused'][] = self::refuse($row, $type, $e);
            } catch (Throwable $e) {
                report($e);
                $results['refused'][] = self::refuse($row, $type, new Conflict('Something went wrong applying this row. Try it again.'));
            }
        }

        if ($unmatched !== []) {
            $results['unmatched'] = $unmatched;
        }
        if ($results['stale'] > 0) {
            StageRows::reflag($batch);
        }
        $left = ImportRow::query()->where('import_batch_id', $batch->getKey())->exists();
        $batch->forceFill(['state' => $left ? 'done' : 'completed', 'results' => $results])->save();

        return $batch;
    }

    /**
     * Each Employee cell of a written row that names nobody, with why it is not filled in.
     *
     * @return list<array{row: int, reason: string}>
     */
    private static function unmatched(ImportRow $row, EmployeeCells $employees): array
    {
        return array_map(fn (string $reason) => ['row' => $row->row, 'reason' => $reason], array_values($employees->unmatched($row->effective())));
    }

    /**
     * Adds each list value the ready rows name that the company lacks, once, through an incoming update applied as the
     * person, so the records that use it find it.
     *
     * @return array<string, array<string, string>> why each value that could not be added was refused, by list and name in lowercase
     */
    private function addLists(User $user, ImportBatch $batch): array
    {
        $refused = [];
        $proposed = [];
        foreach (ImportRow::query()->where('import_batch_id', $batch->getKey())->whereNotNull('proposed')->lazyById(200) as $row) {
            if (ReviewImportRow::standing($row) === 'ready') {
                foreach (ReviewImportRow::proposed($row, $batch->record_type) as [$list, $name]) {
                    $proposed[$list][mb_strtolower($name)] ??= [$name, $row->row];
                }
            }
        }
        foreach ($proposed as $list => $names) {
            foreach ($names as [$name, $line]) {
                if (RecordWriters::MODELS[$list]::query()->where('name', $name)->exists()) {
                    continue;
                }
                try {
                    DB::transaction(function () use ($user, $batch, $list, $name, $line) {
                        $update = (new IncomingUpdate)->forceFill(['import_batch_id' => $batch->getKey(), 'source' => 'spreadsheet', 'row' => $line, 'record_type' => $list,
                            'kind' => 'new', 'record_id' => null, 'source_record_id' => "name:{$name}", 'values' => ['name' => ['old' => null, 'new' => $name]]]);
                        $update->save();
                        app(ApplyIncomingUpdate::class)->applyImported($user, $update);
                    });
                } catch (ValidationException|AuthorizationException|Conflict $e) {
                    $reason = $e instanceof ValidationException ? (collect($e->errors())->flatten()->first() ?? $e->getMessage()) : $e->getMessage();
                    $refused[$list][mb_strtolower($name)] = 'The '.RecordTypes::noun($list)." \"{$name}\" could not be added: {$reason}";
                }
            }
        }

        return $refused;
    }

    /**
     * The refusal for a row naming a list value that could not be added, on the field naming it, or null.
     *
     * @param  array<string, array<string, string>>  $unlisted
     */
    private static function unlistedRefusal(ImportRow $row, string $type, array $unlisted): ?ValidationException
    {
        $lists = RecordTypes::get($type)['values'] ?? null;
        foreach (ReviewImportRow::proposed($row, $type) as [$list, $name]) {
            if (isset($unlisted[$list][mb_strtolower($name)])) {
                $field = $lists !== null && defined($lists.'::LISTS') ? (array_search($list, array_map(fn (array $entry) => $entry[0], $lists::LISTS), true) ?: 'row') : 'row';

                return ValidationException::withMessages([$field => $unlisted[$list][mb_strtolower($name)]]);
            }
        }

        return null;
    }

    /**
     * Changes with each secret value decrypted and the fields in order, to compare.
     *
     * @param  ?array<string, array{old: ?string, new: ?string}>  $changes
     * @return ?array<string, array{old: ?string, new: ?string}>
     */
    private static function opened(string $type, ?array $changes): ?array
    {
        if ($changes === null) {
            return null;
        }
        foreach (array_intersect_key($changes, array_flip(RecordTypes::get($type)['secret'] ?? [])) as $field => $change) {
            $changes[$field] = array_map(fn (?string $value) => $value === null ? null : Crypt::decryptString($value), $change);
        }
        ksort($changes);

        return $changes;
    }

    /**
     * Links the record a row with nothing to write matched to the spreadsheet's id for it, logged as through the
     * spreadsheet, so the next file matches the record by that id even once it is renamed.
     */
    private static function link(ImportBatch $batch, ImportRow $row): void
    {
        $record = $row->record_id === null ? null : RecordWriters::MODELS[$batch->record_type]::query()->whereKey($row->record_id)->first();
        $sourceId = StageRows::sourceIdOf($batch->record_type, $batch->match_on, RecordTypes::open($batch->record_type, ReviewImportRow::carried($row, $batch)));
        if ($record === null || $sourceId === null) {
            return;
        }
        Audit::as(app(AuditContext::class)->actorType() ?? 'user',
            fn () => SourceLink::linkRecord('spreadsheet', $batch->record_type, $sourceId, $record), app(Sources::class)->get('spreadsheet')->name);
    }

    /**
     * Remembers the file's value for each field where the record's was kept, so the next file sending it unchanged does
     * not propose it.
     *
     * @param  list<string>  $kept
     */
    private static function remember(ImportBatch $batch, ImportRow $row, array $kept): void
    {
        if ($kept === [] || $row->record_id === null) {
            return;
        }
        RejectedValue::remember((new IncomingUpdate)->forceFill(['tenant_id' => $batch->tenant_id, 'organization_id' => $batch->organization_id, 'source' => 'spreadsheet',
            'record_type' => $batch->record_type, 'record_id' => $row->record_id, 'source_record_id' => null, 'values' => array_intersect_key($row->changes ?? [], array_flip($kept))]));
    }

    /**
     * Keeps a refused row as one to fix, with why, marking the field the refusal names, or the one its values class says
     * a key of the write class is about.
     *
     * @return array{row: int, reason: string}
     */
    private static function refuse(ImportRow $row, string $type, ValidationException|AuthorizationException|Conflict $e): array
    {
        $errors = $e instanceof ValidationException ? array_map(fn (array $messages) => $messages[0], $e->errors()) : [];
        $reason = $errors === [] ? $e->getMessage() : reset($errors);
        $values = RecordTypes::get($type)['values'] ?? null;
        if ($values !== null && method_exists($values, 'fieldOfError')) {
            foreach ($errors as $key => $message) {
                $errors[$values::fieldOfError($key) ?? $key] ??= $message;
            }
        }
        $row->forceFill(['status' => 'invalid', 'reason' => $reason, 'errors' => array_intersect_key($errors, RecordTypes::fields($type))])->save();

        return ['row' => $row->row, 'reason' => $reason];
    }

    /**
     * How many rows still wait for a decision or a fix, in words ("Decide 2 rows and fix 1 row before completing."), or
     * null when none does.
     */
    public static function pending(ImportBatch $batch): ?string
    {
        $standings = ImportRow::query()->where('import_batch_id', $batch->getKey())->get()->map(ReviewImportRow::standing(...))->countBy();
        $count = fn (int $n) => Number::format($n).' '.Str::plural('row', $n);
        $parts = array_filter([
            ($standings['conflicts'] ?? 0) > 0 ? 'decide '.$count($standings['conflicts']) : null,
            ($standings['fixing'] ?? 0) > 0 ? 'fix '.$count($standings['fixing']) : null,
        ]);

        return $parts === [] ? null : Str::ucfirst(implode(' and ', $parts)).' before completing.';
    }

    private static function authorize(User $user, ImportBatch $batch): void
    {
        Authorize::to($user, 'imports.run');
        if ($batch->source !== 'spreadsheet' || ! RecordTypes::viewable($user, $batch->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }
}

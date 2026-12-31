<?php

namespace App\Imports;

use App\Auth\Actor;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\RejectedValue;
use App\Models\SourceLink;
use App\Support\PublicId;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Keeps every row of a spreadsheet import for review, writing nothing to records, incoming updates or source links.
 * Each row is kept with its values as read and how it reads: invalid with the reason for each field, else matched to
 * the records of the type in the client in view by each of the type's keys the row carries (or the one field picked):
 * new when none matches, changed or unchanged against the one that does, and a conflict when more than one does. Each
 * keeps every record it matched. A row of a type whose values class matches its own way (a device model by its make and model) has
 * that one record or none, and one whose record it may not change is invalid with why. A record the spreadsheet source
 * linked the row's ids to is matched first, and a value someone rejected for a record is left out while the file sends
 * it unchanged; neither link nor memory is written. A row equal to one of the type's CSV template sample rows is not
 * kept and is counted skipped. Rows that repeat another row's
 * key or record, or share its name, are flagged with each other's row numbers. A blank cell is no value, nor is an
 * Employee cell whose email no employee of the client has. Secret values are kept encrypted. A value set for the import counts as the row's own when it is matched, is kept on a row that adds
 * a record and is never proposed for a record that exists. Finishes the queued batch it is given, logged once, with its counts and its invalid rows with
 * why. Needs imports.run.
 */
final class StageRows
{
    /** The rows written in one insert. */
    private const CHUNK = 500;

    /**
     * @param  iterable<int, array<string, ?string>>  $rows  each row's cells by field, keyed by its line in the file
     *
     * @throws AuthorizationException without imports.run
     */
    public function __invoke(?Actor $actor, ImportBatch $batch, iterable $rows): ImportBatch
    {
        Authorize::to($actor, 'imports.run');
        $recordType = $batch->record_type;
        $type = RecordTypes::get($recordType);
        $fields = RecordTypes::fields($recordType);
        $checkboxes = RecordTypes::checkboxes($recordType);
        $defaults = $batch->defaults ?? [];

        $staged = [];
        $read = 0;
        $skipped = 0;
        foreach ($rows as $line => $cells) {
            $values = [];
            foreach (array_intersect_key($cells, $fields) as $field => $value) {
                $value = is_string($value) ? trim($value) : $value;
                if ($value !== null && $value !== '') {
                    $values[$field] = in_array($field, $checkboxes, true) ? Intake::checkbox($value) : $value;
                }
            }
            $read = self::progress($batch, $read);
            if (CsvTemplate::isSample($recordType, $values)) {
                $skipped++;

                continue;
            }
            $taken = RecordTypes::defaultsFor($recordType, $defaults, $values + $defaults);
            $reading = $this->evaluate($actor, $recordType, $values, $batch->match_on, defaults: $taken);
            $staged[$line] = ['row' => $line, ...$reading, 'values' => self::withDefaults($values, $taken, $reading)];
        }
        $flags = self::flagsOf($recordType, $batch->match_on, array_map(fn (array $row) => [$row['values'] + $defaults, $row['record_id']], $staged));

        $counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'conflict' => 0, ...($skipped > 0 ? ['skipped' => $skipped] : [])];
        $refused = [];
        foreach ($staged as $line => $row) {
            if ($row['status'] === 'invalid') {
                $refused[] = ['row' => $line, 'reason' => $row['reason']];
            } else {
                $counts[$row['status']]++;
            }
        }

        return DB::transaction(function () use ($batch, $recordType, $staged, $flags, $counts, $refused, $read) {
            $now = now();
            $inserts = [];
            foreach ($staged as $line => $row) {
                $lineFlags = $flags[$line];
                $inserts[] = [
                    'public_id' => PublicId::generate(ImportRow::PUBLIC_ID_PREFIX), 'tenant_id' => $batch->tenant_id, 'organization_id' => $batch->organization_id,
                    'import_batch_id' => $batch->getKey(), 'row' => $line, 'status' => $row['status'], 'values' => self::json(self::sealValues($recordType, $row['values'])),
                    'reason' => $row['reason'], 'errors' => self::json($row['errors']), 'record_id' => $row['record_id'], 'candidates' => self::json($row['candidates']),
                    'changes' => self::json($row['changes']), 'proposed' => self::json($row['proposed']), 'flags' => self::json($lineFlags),
                    'created_at' => $now, 'updated_at' => $now,
                ];
                if (count($inserts) === self::CHUNK) {
                    DB::table('import_rows')->insert($inserts);
                    $inserts = [];
                }
            }
            if ($inserts !== []) {
                DB::table('import_rows')->insert($inserts);
            }
            $batch->forceFill(['counts' => $counts, 'refused' => $refused, 'state' => 'done', 'progress' => $read])->save();

            return $batch;
        });
    }

    /**
     * How a row reads with the values given: invalid with why, as is one leaving its record without something it needs,
     * else matched to its records and diffed against the one it changes (the one picked among several), or new when it matches none or is to be created as new. A pick that is no
     * longer among the records it matches is dropped. A record the source linked the row's ids to is its one match, before
     * the type's keys. A field someone rejected for the record, while the file sends it unchanged, is left out (a new row
     * whose every value was rejected reads unchanged). On a record picked among several, an identifier the file gives
     * that another of them holds is left out, unless the person typed it. A record among those excluded is never matched.
     * Equipment a row adds is invalid without a custom field its type requires, and so is equipment that exists once the
     * person types another type or chooses the imported one, unless they keep the record's.
     *
     * @param  ?Actor  $actor  who filled the values in, or null for the system
     * @param  array<string, string>  $values  the row's values, secret ones as they read
     * @param  list<string>  $typed  the fields whose value the person typed
     * @param  list<int>  $exclude  the keys of records the row may not match
     * @param  array<string, string>  $defaults  the values set for fields the file has no column for
     * @param  array<string, string>  $choices  "existing" or "imported" for each field a choice is made for
     * @return array{status: string, reason: ?string, errors: array<string, string>, record_id: ?int, candidates: ?list<int>, changes: ?array<string, array{old: ?string, new: ?string}>, proposed: ?list<array{0: string, 1: string}>, picked_id: ?int, as_new: bool}
     *
     * @internal
     */
    public function evaluate(?Actor $actor, string $recordType, array $values, ?string $matchOn, ?int $picked = null, bool $asNew = false, array $typed = [], array $exclude = [], array $defaults = [], array $choices = []): array
    {
        $defaults = array_diff_key($defaults, $values);
        $values += $defaults;
        $type = RecordTypes::get($recordType);
        $keys = $matchOn === null ? $type['keys'] : [$matchOn];
        $fields = RecordTypes::fields($recordType);
        $none = ['record_id' => null, 'candidates' => null, 'changes' => null, 'proposed' => null, 'picked_id' => null, 'as_new' => false];
        if (isset($type['values'])) {
            $values = $type['values']::clean($values);
        }

        $validator = Validator::make(Arr::undot($values), array_intersect_key(RecordTypes::rules($recordType), $type['fields'] + $values), [], array_map(strtolower(...), $fields));
        if ($validator->fails()) {
            $errors = array_map(fn (array $messages) => $messages[0], $validator->errors()->toArray());

            return ['status' => 'invalid', 'reason' => reset($errors), 'errors' => $errors, ...$none];
        }
        $employees = EmployeeCells::of($recordType, $actor);
        if (($errors = $employees->refused($values)) !== []) {
            return ['status' => 'invalid', 'reason' => reset($errors), 'errors' => $errors, ...$none];
        }
        $values = $employees->read($values);

        $sourceIds = self::sourceIds($type, $keys, $values);
        if ($sourceIds === [] && isset($values['name'])) {
            $sourceIds['name'] = "name:{$values['name']}";
        }
        [$candidates, $matchedOn] = $this->linked($recordType, $sourceIds, $exclude) ?? $this->candidates(RecordWriters::MODELS[$recordType], $type, $keys, $values);
        $candidates = array_values(array_filter($candidates, fn (Model $record) => ! in_array($record->getKey(), $exclude, true)));
        if (count($candidates) === 1 && isset($type['values']) && method_exists($type['values'], 'refusal') && ($reason = $type['values']::refusal($candidates[0])) !== null) {
            return ['status' => 'invalid', 'reason' => $reason, 'errors' => [], ...$none];
        }

        $status = match (count($candidates)) {
            0 => 'new',
            1 => 'changed',
            default => 'conflict',
        };
        $asNew = $asNew && $candidates !== [];
        $chosen = collect($candidates)->first(fn (Model $record) => $record->getKey() === $picked);
        $record = match (true) {
            $asNew => null,
            $status === 'changed' => $candidates[0],
            default => $chosen,
        };
        $add = fn () => array_map(fn (string $value) => ['old' => null, 'new' => $value], $values);
        $changes = match (true) {
            $record !== null => ($type['add_only'] ?? false) ? []
                : Intake::diff($recordType, $type, $record, $values, RecordTypes::checkboxes($recordType), $matchedOn[$record->getKey()]),
            $status === 'new' || $asNew => $add(),
            default => null,
        };
        if ($record !== null) {
            $changes = array_diff_key($changes, $defaults);
        }
        if ($changes !== null && $changes !== []) {
            $changes = $this->unrejected($recordType, $record, $record === null ? (array_values($sourceIds)[0] ?? null) : null, $changes);
        }
        if ($changes !== null && $changes !== [] && isset($type['values']) && method_exists($type['values'], 'missing')
            && ($errors = $type['values']::missing($changes, $record, $values)) !== []) {
            return ['status' => 'invalid', 'reason' => reset($errors), 'errors' => $errors, ...$none];
        }
        if ($record !== null && count($candidates) > 1) {
            foreach (array_diff(array_intersect($keys, array_keys($changes)), $typed) as $key) {
                $others = array_filter($candidates, function (Model $other) use ($record, $recordType, $key, $values) {
                    $current = RecordTypes::current($recordType, $other, $key, []);

                    return ! $other->is($record) && (mb_strtolower((string) $current) === mb_strtolower($values[$key]) || RecordTypes::same($recordType, $key, $current, $values[$key]));
                });
                if ($others !== []) {
                    unset($changes[$key]);
                }
            }
        }
        if (in_array($status, ['changed', 'new'], true) && $changes === []) {
            $status = 'unchanged';
        }

        $errors = [];
        if ($recordType === 'assets' && isset($values['type']) && $changes !== null) {
            $taken = ($choices['type'] ?? (in_array('type', $typed, true) ? 'imported' : null)) === 'imported';
            $errors = match (true) {
                $record === null => self::lacking($values, null),
                $taken && isset($changes['type']) => self::lacking(array_diff_key($values, $defaults), $record),
                default => [],
            };
        }

        return ['status' => $errors === [] ? $status : 'invalid', 'reason' => $errors === [] ? null : reset($errors), 'errors' => $errors, 'record_id' => $record?->getKey(),
            'candidates' => $candidates !== [] ? array_map(fn (Model $record) => $record->getKey(), $candidates) : null,
            'changes' => $changes === null ? null : RecordTypes::seal($recordType, $changes),
            'proposed' => $changes !== null && isset($type['values']) && method_exists($type['values'], 'unlisted') ? $type['values']::unlisted($changes) : null,
            'picked_id' => $chosen?->getKey(), 'as_new' => $asNew];
    }

    /**
     * Why equipment would lack a custom field its type requires, by field: the row gives no value and the record holds none.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private static function lacking(array $values, ?Model $record): array
    {
        $errors = [];
        foreach (RecordTypes::requiredOfType($values['type']) as $field) {
            if (! isset($values[$field]) && ($record === null || blank(RecordTypes::current('assets', $record, $field, [])))) {
                $errors[$field] = RecordTypes::fields('assets')[$field]." is required for {$values['type']}.";
            }
        }

        return $errors;
    }

    /**
     * A row's values with those set for the import on a row that adds a record, as the row was read.
     *
     * @param  array<string, ?string>  $values  the values the file gives
     * @param  array<string, string>  $defaults
     * @param  array{status: string, record_id: ?int, as_new: bool}  $read  what evaluate() gives for the row
     * @return array<string, ?string>
     *
     * @internal
     */
    public static function withDefaults(array $values, array $defaults, array $read): array
    {
        $adds = $read['record_id'] === null && ($read['status'] !== 'conflict' || $read['as_new']);

        return $adds ? $values + $defaults : $values;
    }

    /**
     * Values by field with each secret value encrypted.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, ?string>
     *
     * @internal
     */
    public static function sealValues(string $recordType, array $values): array
    {
        return array_map(fn (array $change) => $change['new'], RecordTypes::seal($recordType, array_map(fn (?string $value) => ['old' => null, 'new' => $value], $values)));
    }

    /**
     * Every record of the type the values match: the one its values class matches, else each found by a key the values
     * carry, with the key each was found by.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $type
     * @param  list<string>  $keys
     * @param  array<string, string>  $values
     * @return array{0: list<Model>, 1: array<int, ?string>}
     */
    private function candidates(string $model, array $type, array $keys, array $values): array
    {
        if (isset($type['values']) && method_exists($type['values'], 'matching')) {
            [$record, $matchedOn] = $type['values']::matching($values);

            return $record === null ? [[], []] : [[$record], [$record->getKey() => $matchedOn]];
        }
        $found = [];
        $matchedOn = [];
        foreach ($keys as $key) {
            if (! isset($values[$key])) {
                continue;
            }
            $query = $model::query();
            isset($type['values']) ? $type['values']::whereValue($query, $key, $values[$key]) : $query->where($key, $values[$key]);
            foreach ($query->limit(10)->get() as $record) {
                $found[$record->getKey()] ??= $record;
                $matchedOn[$record->getKey()] ??= $key;
            }
        }

        return [array_values($found), $matchedOn];
    }

    /**
     * Flags again each row of the batch that repeats another's key or record, or shares its name, as its values read with
     * the person's edits. A skipped row is left out and carries no flags. Only rows whose flags change are written.
     *
     * @internal
     */
    public static function reflag(ImportBatch $batch): void
    {
        $rows = ImportRow::query()->where('import_batch_id', $batch->getKey())->get(['id', 'row', 'values', 'edits', 'record_id', 'flags', 'skipped'])->keyBy('row');
        $kept = $rows->reject(fn (ImportRow $row) => $row->skipped);
        $flags = self::flagsOf($batch->record_type, $batch->match_on, $kept->map(fn (ImportRow $row) => [ReviewImportRow::carried($row, $batch), $row->record_id])->all()) + $rows->map(fn () => null)->all();
        foreach ($rows as $line => $row) {
            if ($row->flags !== $flags[$line]) {
                ImportRow::query()->whereKey($row->getKey())->update(['flags' => self::json($flags[$line])]);
            }
        }
    }

    /**
     * The flags of each row: the other rows that repeat one of its keys (in any letter case) or its record (`repeated`),
     * and those sharing its name when the type is not matched on names (`shared_name`); null for none.
     *
     * @param  array<int, array{0: array<string, string>, 1: ?int}>  $rows  each row's values and the record it changes, by line
     * @return array<int, ?array<string, list<int>>>
     */
    private static function flagsOf(string $recordType, ?string $matchOn, array $rows): array
    {
        $type = RecordTypes::get($recordType);
        $keys = $matchOn === null ? $type['keys'] : [$matchOn];
        $groups = ['repeated' => [], 'shared_name' => []];
        foreach ($rows as $line => [$values, $recordId]) {
            $clean = isset($type['values']) ? $type['values']::clean($values) : $values;
            foreach (self::sourceIds($type, $keys, $clean) as $id) {
                $groups['repeated'][mb_strtolower($id)][] = $line;
            }
            if ($recordId !== null) {
                $groups['repeated']["record:{$recordId}"][] = $line;
            }
            if (isset($clean['name']) && ! in_array('name', $keys, true)) {
                $groups['shared_name'][mb_strtolower($clean['name'])][] = $line;
            }
        }

        $flags = array_fill_keys(array_keys($rows), null);
        foreach ($groups as $flag => $byValue) {
            foreach (array_filter($byValue, fn (array $lines) => count(array_unique($lines)) > 1) as $lines) {
                foreach ($lines as $line) {
                    $flags[$line][$flag] = array_values(array_unique([...$flags[$line][$flag] ?? [], ...array_diff($lines, [$line])]));
                }
            }
        }

        return $flags;
    }

    /**
     * The source's first id for a row of a file: from the first key it carries, else from its name, else null.
     *
     * @param  array<string, string>  $values
     *
     * @internal
     */
    public static function sourceIdOf(string $recordType, ?string $matchOn, array $values): ?string
    {
        $type = RecordTypes::get($recordType);
        $values = isset($type['values']) ? $type['values']::clean($values) : $values;
        $ids = self::sourceIds($type, $matchOn === null ? $type['keys'] : [$matchOn], $values);

        return array_values($ids)[0] ?? (isset($values['name']) ? "name:{$values['name']}" : null);
    }

    /**
     * The source's ids for a row of a file, by the key each is made from: its values class's own, else one for each key
     * it carries ("name:West Branch").
     *
     * @param  array<string, mixed>  $type
     * @param  list<string>  $keys
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private static function sourceIds(array $type, array $keys, array $values): array
    {
        if (isset($type['values']) && method_exists($type['values'], 'sourceIds')) {
            return $type['values']::sourceIds($values);
        }
        $ids = [];
        foreach (array_intersect($keys, array_keys($values)) as $key) {
            $ids[$key] = "{$key}:{$values[$key]}";
        }

        return $ids;
    }

    /**
     * The record the spreadsheet source linked one of the row's ids to, trying them in order, as the one record it
     * matches with the key that id was made from; null when nothing is linked, or only an excluded record. Nothing is
     * written.
     *
     * @param  array<string, string>  $sourceIds
     * @param  list<int>  $exclude
     * @return array{0: list<Model>, 1: array<int, ?string>}|null
     */
    private function linked(string $recordType, array $sourceIds, array $exclude = []): ?array
    {
        foreach ($sourceIds as $key => $sourceId) {
            $link = SourceLink::query()->where('source', 'spreadsheet')->whereNull('source_connection_id')->where('record_type', $recordType)->where('external_id', $sourceId)->first();
            $record = $link === null ? null : RecordWriters::MODELS[$recordType]::query()->whereKey($link->record_id)->first();
            if ($record !== null && ! in_array($record->getKey(), $exclude, true)) {
                return [[$record], [$record->getKey() => $key]];
            }
        }

        return null;
    }

    /**
     * The changes left once those someone rejected for the record, and the file sends again unchanged, are dropped: the
     * fields of a record one by one, a new record's only when every value is unchanged. Nothing is written.
     *
     * @param  array<string, array{old: ?string, new: string}>  $changes
     * @return array<string, array{old: ?string, new: string}>
     */
    private function unrejected(string $recordType, ?Model $record, ?string $sourceId, array $changes): array
    {
        $memory = RejectedValue::of('spreadsheet', $recordType, $record?->getKey(), $sourceId);
        if ($memory === null) {
            return $changes;
        }
        $remembered = RecordTypes::open($recordType, $memory->values);
        $unchanged = array_filter($changes, fn (array $change, string $field) => ($remembered[$field] ?? null) === $change['new'], ARRAY_FILTER_USE_BOTH);
        if ($record === null) {
            return count($unchanged) === count($changes) ? [] : $changes;
        }

        return array_diff_key($changes, $unchanged);
    }

    /** Saves on the batch every hundred rows how many have been read, committed on its own so a page polling the batch sees it. */
    private static function progress(ImportBatch $batch, int $read): int
    {
        if (++$read % 100 === 0) {
            ImportBatch::query()->whereKey($batch->getKey())->update(['progress' => $read]);
        }

        return $read;
    }

    private static function json(mixed $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR);
    }
}

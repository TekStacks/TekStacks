<?php

namespace App\Imports;

use App\Auth\Actor;
use App\Jobs\RunSpreadsheetImport;
use App\Models\ImportBatch;
use App\Models\User;
use App\Writes\Authorize;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A CSV with a header row, read from the spreadsheet source into one batch whose rows are kept for review. Each
 * column goes to the field the mapping names for it, or is left out; without a mapping the columns are guessed from
 * their headers. Rows are matched on the record type's keys, or on the one field the importer picked. An Excel
 * workbook, a file over the row cap, a field the type cannot be matched on, or a file with no column to match on is
 * refused whole before any work, and so is a mapping leaving a field new records need with neither a column nor a value
 * set for it. Any other file is kept and imported by a queued job with its mapping and match field,
 * in the client it was uploaded in, as the person who uploaded it. A cell that is not UTF-8 is read as Windows-1252.
 * Needs imports.run and the permission to see the record type.
 *
 * @api
 */
final class ImportSpreadsheet
{
    /**
     * Checks the file and the mapping, and queues its import.
     *
     * @param  list<?string>|null  $columns  the field each column goes to by its position (a key of RecordTypes::fields()),
     *                                       null to leave it out; null to guess them all
     * @param  string|null  $matchOn  the one field rows are matched on, in place of the record type's keys
     * @param  array<int, ?string>  $labels  the label of each column going to a field that takes several columns, by its
     *                                       position: each of its values is given that label
     * @param  array<string, ?string>  $defaults  the value each new record takes for a field no column goes to, by field
     * @return ImportBatch the queued batch, which the job fills in
     *
     * @throws ValidationException when the file, the mapping, a value set for a field or a label is refused
     * @throws AuthorizationException without imports.run, or without the permission to see the record type
     */
    public function __invoke(?Actor $actor, string $recordType, string $path, ?array $columns = null, ?string $matchOn = null, array $labels = [], array $defaults = []): ImportBatch
    {
        Authorize::to($actor, 'imports.run');
        if (! RecordTypes::viewable($actor, $recordType)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
        $keys = self::keys($recordType, $matchOn);

        if ($refusal = SpreadsheetRows::refusal($path, $recordType)) {
            throw ValidationException::withMessages(['file' => $refusal]);
        }
        $headers = self::headers($path);
        if ($columns === null) {
            $columns = self::guess($recordType, $headers);
            if (array_intersect($keys, self::covered($recordType, $columns)) === []) {
                $named = implode(' or ', array_map(fn (string $key) => "\"{$key}\"", $keys));
                throw ValidationException::withMessages(['file' => "The file needs a {$named} column in its first row."]);
            }
        } else {
            self::check($recordType, $columns, $matchOn, $defaults, self::equipmentTypes($recordType, $path, $columns, $defaults), $actor);
        }
        $defaults = self::defaults($actor, $recordType, $columns, $defaults);
        $labels = self::labelsOf($recordType, $columns, $labels);

        $file = Str::random(40);
        $stream = fopen($path, 'r');
        try {
            Storage::disk('imports')->writeStream($file, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $batch = (new ImportBatch)->forceFill([
            'source' => 'spreadsheet', 'record_type' => $recordType, 'started_by_user_id' => $actor instanceof User ? $actor->getKey() : null,
            'state' => 'queued', 'progress' => 0, 'columns' => array_map(fn (int $i) => $columns[$i] ?? null, array_keys($headers)),
            'labels' => $labels === [] ? null : array_map(fn (int $i) => $labels[$i] ?? null, array_keys($headers)),
            'defaults' => $defaults === [] ? null : $defaults, 'match_on' => $matchOn,
            'total' => SpreadsheetRows::count($path), 'file' => $file, 'counts' => ['new' => 0, 'changed' => 0, 'unchanged' => 0], 'refused' => [],
        ]);
        $batch->save();
        RunSpreadsheetImport::dispatch($batch->getKey());

        return $batch;
    }

    /**
     * Reads a queued batch's file into rows kept for review, each column to the field its mapping names, matching rows
     * on the field the batch names, if any. The caller sets the batch's company and client first.
     */
    public function run(?Actor $actor, ImportBatch $batch, string $path): ImportBatch
    {
        $rows = SpreadsheetRows::read($path);
        $rows->next();

        return app(StageRows::class)($actor, $batch, self::rows($rows, $batch->record_type, $batch->columns, $batch->labels ?? []));
    }

    /**
     * The file's headers, in order.
     *
     * @return list<string>
     */
    public static function headers(string $path): array
    {
        $handle = fopen($path, 'r');
        try {
            return array_map(self::header(...), fgetcsv($handle) ?: []);
        } finally {
            fclose($handle);
        }
    }

    /**
     * A sample of each column: its first value that is not blank in the first rows of the file, or an empty string.
     *
     * @param  int  $rows  how many data rows to look through
     * @return list<string> by column, in the order of the headers
     */
    public static function samples(string $path, int $rows = 20): array
    {
        $read = SpreadsheetRows::read($path);
        $samples = array_fill(0, count($read->current() ?? []), '');
        for ($read->next(); $read->valid() && $rows-- > 0; $read->next()) {
            foreach ($samples as $i => $sample) {
                if ($sample === '' && trim($read->current()[$i] ?? '') !== '') {
                    $samples[$i] = self::utf8(trim($read->current()[$i]));
                }
            }
        }

        return $samples;
    }

    /**
     * The field each header names by its key, its label, another name the record type accepts or the label of one of
     * the company's custom fields for it, case aside. A header naming no field, or a field an earlier column took that
     * takes only one column, is left out (null).
     *
     * @param  list<string>  $headers
     * @return list<?string>
     */
    public static function guess(string $recordType, array $headers): array
    {
        $type = RecordTypes::get($recordType);
        $names = [];
        foreach ($type['fields'] as $key => $label) {
            $names[Str::lower($key)] ??= $key;
            $names[Str::lower($label)] ??= $key;
        }
        foreach ($type['aliases'] as $alias => $key) {
            $names[Str::lower($alias)] ??= $key;
        }
        foreach (array_diff_key(RecordTypes::fields($recordType), $type['fields']) as $key => $label) {
            $names[Str::lower($label)] ??= $key;
            $names[Str::lower(substr($key, strlen('custom.')))] ??= $key;
        }

        $taken = [];
        $several = $type['several'] ?? [];

        return array_map(function (string $header) use ($names, $several, &$taken) {
            $field = $names[Str::lower($header)] ?? null;
            if ($field === null || isset($taken[$field])) {
                return null;
            }
            if (! in_array($field, $several, true)) {
                $taken[$field] = true;
            }

            return $field;
        }, $headers);
    }

    /**
     * The label each column's values take when it goes to a field that takes several columns, as the mapping step first
     * offers it: its header, or none when the header only names such a field.
     *
     * @param  list<string>  $headers
     * @return list<string>
     */
    public static function labels(string $recordType, array $headers): array
    {
        $several = RecordTypes::get($recordType)['several'] ?? [];
        $guessed = self::guess($recordType, $headers);

        return array_map(fn (string $header, int $i) => in_array($guessed[$i], $several, true) ? '' : mb_substr($header, 0, 60), $headers, array_keys($headers));
    }

    /**
     * Refuses a mapping that names a field the record type does not have, sends two columns to a field that takes one,
     * leaves every field rows are matched on without a column, sets a value its field does not take, or leaves a field each
     * row, each new record or one of the equipment types the rows are of needs with neither a column nor a value.
     *
     * @param  list<?string>  $columns
     * @param  string|null  $matchOn  the one field rows are matched on, in place of the record type's keys
     * @param  array<string, ?string>  $defaults  the value set for each field no column goes to, by field
     * @param  list<string>  $equipmentTypes  what equipmentTypes() gives for the file
     * @param  ?Actor  $actor  who sets the values, or null for the system
     *
     * @throws ValidationException
     */
    public static function check(string $recordType, array $columns, ?string $matchOn = null, array $defaults = [], array $equipmentTypes = [], ?Actor $actor = null): void
    {
        $keys = self::keys($recordType, $matchOn);
        $fields = RecordTypes::fields($recordType);
        $mapped = array_values(array_filter($columns, fn ($field) => $field !== null && $field !== ''));

        if (array_diff($mapped, array_keys($fields)) !== []) {
            throw ValidationException::withMessages(['columns' => 'Pick a field from the list for each column, or leave it out.']);
        }
        foreach (array_count_values($mapped) as $field => $count) {
            if ($count > 1 && ! in_array($field, RecordTypes::get($recordType)['several'] ?? [], true)) {
                throw ValidationException::withMessages(['columns' => "Only one column can go to {$fields[$field]}."]);
            }
        }
        if (array_intersect($keys, self::covered($recordType, $mapped)) === []) {
            $named = implode(' or ', array_map(fn (string $key) => $fields[$key], $keys));
            throw ValidationException::withMessages(['columns' => "Map a column to {$named}: rows are matched on it."]);
        }

        $given = [...self::covered($recordType, $mapped), ...array_keys(self::defaults($actor, $recordType, $columns, $defaults))];
        $missing = array_diff(array_unique([...RecordTypes::required($recordType), ...RecordTypes::requiredForNew($recordType, $equipmentTypes)]), $given);
        if ($missing !== []) {
            if (($refused = EmployeeCells::of($recordType, $actor)->refused(array_flip($missing))) !== []) {
                throw ValidationException::withMessages(['defaults' => implode(' ', $refused)]);
            }
            $ofTypes = array_intersect_key(RecordTypes::typesWith($recordType, $equipmentTypes), array_flip($missing));
            [$settable, $own] = collect($missing)->diff(array_keys($ofTypes))->partition(fn (string $field) => RecordTypes::takesDefault($recordType, $field));
            $named = fn (Collection $group, string $what) => $group->isEmpty() ? null
                : $group->map(fn (string $field) => $fields[$field])->join(', ', ' and ').($group->count() === 1 ? ' needs ' : ' need ').$what;
            throw ValidationException::withMessages(['defaults' => implode(' ', array_filter([$named($settable, 'a column or a default value.'), $named($own, 'a column.'),
                ...array_map(fn (string $field, array $types) => "{$fields[$field]} is required for ".Arr::join($types, ', ', ' and ').': map a column to it or give it a default value.', array_keys($ofTypes), $ofTypes)]))]);
        }
    }

    /**
     * The names of the types an equipment file's rows are of: those its Type column holds, once each in any letter case,
     * else the default type. None for another record type.
     *
     * @param  list<?string>  $columns
     * @param  array<string, ?string>  $defaults  by field
     * @return list<string>
     */
    public static function equipmentTypes(string $recordType, string $path, array $columns, array $defaults): array
    {
        if ($recordType !== 'assets') {
            return [];
        }
        $column = array_search('type', $columns, true);
        if ($column === false) {
            return array_values(array_filter([trim((string) ($defaults['type'] ?? ''))], filled(...)));
        }
        $names = [];
        $rows = SpreadsheetRows::read($path);
        for ($rows->next(); $rows->valid(); $rows->next()) {
            $name = trim(self::utf8($rows->current()[$column] ?? ''));
            if ($name !== '') {
                $names[mb_strtolower($name)] ??= $name;
            }
        }

        return array_values($names);
    }

    /**
     * The values set for fields no column goes to, trimmed and as the record type reads them, blank ones and those of a
     * field a column goes to left out.
     *
     * @param  list<?string>  $columns
     * @param  array<string, ?string>  $defaults  by field
     * @return array<string, string>
     *
     * @throws ValidationException when the type has no such field, the field tells records apart, a value does not fit its
     *                             field, or an Employee field's names nobody or is set by someone who cannot see employees
     */
    public static function defaults(?Actor $actor, string $recordType, array $columns, array $defaults): array
    {
        $fields = RecordTypes::fields($recordType);
        $checkboxes = RecordTypes::checkboxes($recordType);
        $values = [];
        foreach (array_diff_key($defaults, array_flip(self::covered($recordType, $columns))) as $field => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            if (! isset($fields[$field])) {
                throw ValidationException::withMessages(['defaults' => 'Pick a field from the list for each default value.']);
            }
            if (! RecordTypes::takesDefault($recordType, $field)) {
                throw ValidationException::withMessages(['defaults' => "{$fields[$field]} cannot have a default value: each record has its own."]);
            }
            $values[$field] = in_array($field, $checkboxes, true) ? Intake::checkbox($value) : $value;
        }
        $class = RecordTypes::get($recordType)['values'] ?? null;
        $values = $class === null ? $values : $class::clean($values);
        Validator::make(Arr::undot($values), array_intersect_key(RecordTypes::rules($recordType), $values), [], array_map(strtolower(...), $fields))->validate();
        $employees = EmployeeCells::of($recordType, $actor);
        if (($errors = $employees->refused($values) + $employees->unmatched($values)) !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    /**
     * The fields a mapping gives rows a value for: those its columns go to, and a field joined from a column it maps,
     * such as an employee's name from a first or last name.
     *
     * @param  list<?string>  $columns
     * @return list<string>
     */
    public static function covered(string $recordType, array $columns): array
    {
        $mapped = array_values(array_filter($columns, fn ($field) => $field !== null && $field !== ''));
        foreach (RecordTypes::get($recordType)['joins'] ?? [] as $field => $parts) {
            if (array_intersect($parts, $mapped) !== []) {
                $mapped[] = $field;
            }
        }

        return $mapped;
    }

    /**
     * The fields rows are matched on: the one picked, else the record type's keys.
     *
     * @return list<string>
     *
     * @throws ValidationException when the record type cannot be matched on the picked field
     */
    private static function keys(string $recordType, ?string $matchOn): array
    {
        $type = RecordTypes::get($recordType);
        if ($matchOn === null) {
            return $type['keys'];
        }
        if (! in_array($matchOn, $type['match'], true)) {
            $field = RecordTypes::fields($recordType)[$matchOn] ?? $matchOn;
            throw ValidationException::withMessages(['match_on' => "{$type['label']} cannot be matched on {$field}."]);
        }

        return [$matchOn];
    }

    /**
     * The label of each column going to a field that takes several, by position, trimmed, a blank one left out.
     *
     * @param  list<?string>  $columns
     * @param  array<int, ?string>  $labels
     * @return array<int, string>
     *
     * @throws ValidationException when a label is longer than 60 characters or holds a comma
     */
    private static function labelsOf(string $recordType, array $columns, array $labels): array
    {
        $fields = RecordTypes::fields($recordType);
        $kept = [];
        foreach ($columns as $i => $field) {
            $label = trim((string) ($labels[$i] ?? ''));
            if ($label === '' || ! in_array($field, RecordTypes::get($recordType)['several'] ?? [], true)) {
                continue;
            }
            $named = 'A '.RecordTypes::midSentence($fields[$field]).' label';
            match (true) {
                mb_strlen($label) > 60 => throw ValidationException::withMessages(["labels.{$i}" => "{$named} can be at most 60 characters."]),
                str_contains($label, ',') => throw ValidationException::withMessages(["labels.{$i}" => "{$named} cannot hold a comma."]),
                default => $kept[$i] = $label,
            };
        }

        return $kept;
    }

    private static function header(mixed $cell): string
    {
        return trim(self::utf8((string) $cell), " \t\n\r\0\x0B\u{FEFF}");
    }

    /** A cell as UTF-8: one that is not is read as Windows-1252, which Excel writes for a plain CSV. */
    private static function utf8(string $cell): string
    {
        return mb_check_encoding($cell, 'UTF-8') ? $cell : mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
    }

    /**
     * Each data row's cells by field, keyed by its line in the file. Blank rows are skipped. A field several columns go
     * to holds each of their cells that is not blank, by commas, each labeled with its column's label.
     *
     * @param  Generator<int, list<string>>  $rows
     * @param  list<?string>  $header
     * @param  array<int, ?string>  $labels  the label of each column by its position
     * @return Generator<int, array<string, ?string>>
     */
    private static function rows(Generator $rows, string $recordType, array $header, array $labels): Generator
    {
        $several = RecordTypes::get($recordType)['several'] ?? [];
        for (; $rows->valid(); $rows->next()) {
            [$line, $row] = [$rows->key(), $rows->current()];
            if (array_filter($row, filled(...)) === []) {
                continue;
            }
            $cells = [];
            foreach ($header as $i => $field) {
                if ($field === null) {
                    continue;
                }
                $cell = isset($row[$i]) ? self::utf8($row[$i]) : null;
                if (! in_array($field, $several, true)) {
                    $cells[$field] = $cell;
                } elseif (trim((string) $cell) !== '') {
                    $cells[$field] = implode(', ', array_filter([$cells[$field] ?? null, RecordTypes::labeled($recordType, trim($cell), $labels[$i] ?? null)]));
                }
            }
            yield $line => $cells;
        }
    }
}

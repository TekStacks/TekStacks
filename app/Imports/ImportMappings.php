<?php

namespace App\Imports;

use App\Auth\Actor;
use App\Models\ImportMapping;
use App\Writes\Authorize;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves, renames and deletes a company's named column mappings. A name is unique among the mappings of one record
 * type, case aside, and saving under a name the type already has replaces that mapping's columns and default values. Each needs
 * imports.run and is logged on the mapping.
 */
final class ImportMappings
{
    /**
     * @param  list<string>  $headers  the file's headers, in order
     * @param  list<?string>  $columns  the field each column goes to by its position (a key of RecordTypes::fields()), null to leave it out
     * @param  array<string, ?string>  $defaults  the value set for each field no column goes to, by field
     *
     * @throws ValidationException when the name, a field or a value is refused
     */
    public function save(?Actor $actor, string $recordType, string $name, array $headers, array $columns, array $defaults = []): ImportMapping
    {
        Authorize::to($actor, 'imports.run');
        $name = trim($name);
        $columns = array_map(fn ($header, int $i) => ['header' => Str::lower(trim((string) $header)), 'field' => $columns[$i] ?? null],
            array_values($headers), array_keys(array_values($headers)));

        Validator::make(['name' => $name, 'columns' => $columns], [
            'name' => ['required', 'string', 'max:100'],
            'columns' => ['array', 'max:500'],
            'columns.*.field' => ['nullable', Rule::in(array_keys(RecordTypes::fields($recordType)))],
        ], ['columns.*.field.in' => 'Pick a field from the list for each column, or leave it out.'])->validate();
        $defaults = ImportSpreadsheet::defaults($actor, $recordType, array_column($columns, 'field'), $defaults);

        $mapping = ImportMapping::query()->where('record_type', $recordType)->where('name', $name)->first()
            ?? (new ImportMapping)->forceFill(['record_type' => $recordType, 'name' => $name]);
        $mapping->forceFill(['columns' => $columns, 'defaults' => $defaults === [] ? null : $defaults])->save();

        return $mapping;
    }

    /** @throws ValidationException when the name is empty, too long or another mapping of the type has it */
    public function rename(?Actor $actor, ImportMapping $mapping, string $name): void
    {
        Authorize::to($actor, 'imports.run');
        $name = trim($name);
        $label = RecordTypes::noun($mapping->record_type);

        Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:100',
            fn (string $attribute, mixed $value, \Closure $fail) => ImportMapping::query()->where('record_type', $mapping->record_type)
                ->where('name', $value)->whereKeyNot($mapping->getKey())->exists() && $fail("There is already a {$label} mapping named {$value}.")]])->validate();

        $mapping->forceFill(['name' => $name])->save();
    }

    public function delete(?Actor $actor, ImportMapping $mapping): void
    {
        Authorize::to($actor, 'imports.run');

        $mapping->delete();
    }
}

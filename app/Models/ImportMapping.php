<?php

namespace App\Models;

use App\Audit\Audited;
use App\Imports\ImportSpreadsheet;
use App\Imports\RecordTypes;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A company's named column mapping for spreadsheets of one record type: each column of the file it was saved from, in
 * order, by its header in lower case with the field it goes to (`columns`, null for a column left out), and the value
 * set for each field no column goes to (`defaults`, by field), offered on the next upload of that type.
 */
class ImportMapping extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'map';

    protected function casts(): array
    {
        return ['columns' => 'array', 'defaults' => 'array'];
    }

    /**
     * The field each of a file's headers goes to. A header this mapping knows gets its saved field while that is still
     * a field of the type, matched by occurrence when a header repeats; the rest are guessed from the fields left.
     *
     * @param  list<string>  $headers
     * @return list<?string>
     */
    public function columnsFor(array $headers): array
    {
        $fields = RecordTypes::fields($this->record_type);
        $saved = [];
        foreach ($this->columns as $column) {
            $saved[$column['header']][] = $column['field'];
        }

        $known = [];
        $seen = [];
        foreach ($headers as $i => $header) {
            $key = Str::lower($header);
            $occurrence = $seen[$key] = ($seen[$key] ?? -1) + 1;
            if (array_key_exists($occurrence, $saved[$key] ?? [])) {
                $known[$i] = $saved[$key][$occurrence];
            }
        }

        $columns = array_fill(0, count($headers), null);
        $taken = [];
        $several = RecordTypes::get($this->record_type)['several'] ?? [];
        foreach ($known as $i => $field) {
            if ($field !== null && isset($fields[$field]) && ! isset($taken[$field])) {
                $columns[$i] = $field;
                if (! in_array($field, $several, true)) {
                    $taken[$field] = true;
                }
            }
        }
        $guessed = ImportSpreadsheet::guess($this->record_type, array_map(fn (int $i) => array_key_exists($i, $known) ? '' : $headers[$i], array_keys($headers)));
        foreach ($guessed as $i => $field) {
            if ($field !== null && ! isset($taken[$field])) {
                $columns[$i] = $field;
            }
        }

        return $columns;
    }
}

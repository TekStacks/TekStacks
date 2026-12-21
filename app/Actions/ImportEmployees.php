<?php

namespace App\Actions;

use App\Auth\Actor;
use App\Imports\SpreadsheetRows;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * People from a CSV with a header row. Recognized columns: name, email,
 * location, department, job_title (or title), phone, mobile and extension. A location or department not in the list is added to
 * it. A row whose email matches someone in the
 * organization updates them; any other row adds a person. A row that fails
 * validation is skipped and reported, never half imported. A file with more rows than the
 * people cap is refused whole. Needs employees.manage; a null actor is the system.
 */
class ImportEmployees
{
    private const ALIASES = ['title' => 'job_title', 'job title' => 'job_title', 'full name' => 'name', 'e-mail' => 'email',
        'office phone' => 'phone', 'desk phone' => 'phone', 'telephone' => 'phone', 'mobile phone' => 'mobile', 'cell' => 'mobile', 'ext' => 'extension'];

    /**
     * @return array{added: int, updated: int, skipped: list<string>}
     */
    public function __invoke(?Actor $actor, string $path): array
    {
        Authorize::to($actor, 'employees.manage');

        if ($refusal = SpreadsheetRows::refusal($path, 'people')) {
            return ['added' => 0, 'updated' => 0, 'skipped' => [$refusal]];
        }

        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => self::ALIASES[$k = Str::lower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}"))] ?? $k, fgetcsv($handle) ?: []);

        if (! in_array('name', $header, true)) {
            fclose($handle);

            return ['added' => 0, 'updated' => 0, 'skipped' => ['The file needs a "name" column in its first row.']];
        }

        $result = ['added' => 0, 'updated' => 0, 'skipped' => []];
        $line = 1;

        DB::transaction(function () use ($handle, $header, &$result, &$line) {
            while (($row = fgetcsv($handle)) !== false) {
                $line++;

                if ($row === [null] || array_filter($row, filled(...)) === []) {
                    continue;
                }

                $data = array_intersect_key(
                    array_map(fn ($v) => filled($v) ? trim($v) : null, array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null))),
                    array_flip(['name', 'email', 'location', 'department', 'job_title', 'phone', 'mobile', 'extension']),
                );

                $validator = Validator::make($data, [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['nullable', 'email', 'max:255'],
                    'location' => ['nullable', 'string', 'max:120'],
                    'department' => ['nullable', 'string', 'max:255'],
                    'job_title' => ['nullable', 'string', 'max:255'],
                    'phone' => ['nullable', 'string', 'max:40'],
                    'mobile' => ['nullable', 'string', 'max:40'],
                    'extension' => ['nullable', 'string', 'max:20'],
                ]);

                if ($validator->fails()) {
                    $result['skipped'][] = "Row {$line}: ".$validator->errors()->first();

                    continue;
                }

                $existing = filled($data['email'] ?? null) ? Employee::where('email', Str::lower($data['email']))->first() : null;

                // Only a column the file has changes anything: a sheet without a location column leaves locations alone.
                foreach (['department' => Department::class, 'location' => Location::class] as $column => $list) {
                    if (array_key_exists($column, $data)) {
                        $data[$column.'_id'] = filled($data[$column]) ? $list::named($data[$column])->getKey() : null;
                        unset($data[$column]);
                    }
                }

                if ($existing) {
                    $existing->update($data);
                    $result['updated']++;
                } else {
                    Employee::create($data);
                    $result['added']++;
                }
            }
        });

        fclose($handle);

        return $result;
    }
}

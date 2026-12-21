<?php

namespace App\Catalog;

use App\Auth\Actor;
use App\Imports\SpreadsheetRows;
use App\Models\DeviceModel;
use App\Models\Manufacturer;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A company's own device models, the ones its asset form picks from besides any shared library: added, edited and
 * imported from a CSV. Needs assets.create, as adding equipment does; a null actor is the system. Each change is a new
 * version, and the model's audit trail records it.
 */
class OwnDeviceModels
{
    /**
     * What a company's own list shows: what it added and that is not (yet) in a shared library.
     *
     * @return Builder<DeviceModel>
     */
    public static function of(Tenant $tenant): Builder
    {
        return DeviceModel::query()->where('added_by_company_id', $tenant->getKey())->where('library_status', '!=', DeviceModel::LISTED);
    }

    /** Whether the company may still change it: its own, and not sent to a shared library for review. */
    public static function editable(DeviceModel $entry, Tenant $tenant): bool
    {
        return (int) $entry->added_by_company_id === (int) $tenant->getKey() && in_array($entry->library_status, [DeviceModel::PRIVATE, DeviceModel::REJECTED], true);
    }

    /** @param  array<string, mixed>  $attributes  the model's columns, as DeviceFields::attributes() gives them */
    public function add(?Actor $actor, array $attributes): DeviceModel
    {
        Authorize::to($actor, 'assets.create');
        $tenant = app(Tenancy::class)->tenant();
        app(Library::class)->adding($tenant);
        if ($this->existing($attributes['make'], $attributes['model'], $tenant)) {
            throw ValidationException::withMessages(['model' => 'This device model is already listed.']);
        }
        $key = ModelMatch::key($attributes['model']);

        return DB::transaction(function () use ($attributes, $key, $tenant) {
            $entry = new DeviceModel;
            $entry->forceFill([...$attributes, 'match_key' => $key, 'slug' => Str::limit(Str::slug($attributes['make'].' '.$attributes['model']).'-'.Str::lower(Str::random(6)), 200, ''),
                'source' => 'company', 'version' => 1, 'added_by_company_id' => $tenant->getKey(), 'library_status' => DeviceModel::PRIVATE])->save();
            DB::table('device_model_versions')->insert(['device_model_id' => $entry->id, 'version' => 1, 'data' => json_encode($attributes), 'reason' => 'Added by a company', 'created_at' => now()]);

            return $entry->fresh();
        });
    }

    /**
     * A make of the company's own, for its device models and equipment, where no shared library lists the makers. Needs
     * assets.create, as adding a device model does.
     */
    public function addMake(?Actor $actor, string $name): Manufacturer
    {
        Authorize::to($actor, 'assets.create');
        if (! app(Library::class)->ownMakes()) {
            throw ValidationException::withMessages(['name' => 'Makes come from the device library.']);
        }
        $name = trim($name);
        Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:80', 'regex:'.DeviceFields::NAME_PATTERN]],
            ['name.regex' => 'Use the make as the maker writes it: letters and digits, with spaces, dots, dashes, slashes, plus, or brackets.'])->validate();
        if (collect(DeviceFields::makes())->merge(Manufacturer::query()->pluck('name'))->contains(fn (string $make) => ModelMatch::key($make) === ModelMatch::key($name))) {
            throw ValidationException::withMessages(['name' => 'This make is already listed.']);
        }

        return Manufacturer::create(['name' => $name]);
    }

    /** @param  array<string, mixed>  $attributes  the columns to change */
    public function update(?Actor $actor, DeviceModel $entry, array $attributes): DeviceModel
    {
        Authorize::to($actor, 'assets.create');
        $tenant = app(Tenancy::class)->tenant();
        abort_unless(self::editable($entry, $tenant), 403);
        $same = $this->existing($attributes['make'] ?? $entry->make, $attributes['model'] ?? $entry->model, $tenant);
        if ($same && ! $same->is($entry)) {
            throw ValidationException::withMessages(['model' => 'This device model is already listed.']);
        }

        DB::transaction(function () use ($entry, $attributes) {
            $version = $entry->version + 1;
            $entry->forceFill([...$attributes, 'match_key' => ModelMatch::key($attributes['model'] ?? $entry->model), 'version' => $version])->save();
            DB::table('device_model_versions')->insert(['device_model_id' => $entry->id, 'version' => $version, 'data' => json_encode($attributes), 'reason' => 'Edited by the company that added it', 'created_at' => now()]);
        });

        return $entry->fresh();
    }

    /** The model under this make and model name (or one of its other names) that the company sees, or null. */
    public function existing(string $make, string $model, Tenant $tenant): ?DeviceModel
    {
        $key = ModelMatch::key($model);

        return DeviceModel::query()->visibleTo($tenant)
            ->whereRaw("REGEXP_REPLACE(LOWER(make), '[^a-z0-9]', '') = ?", [ModelMatch::key($make)])
            ->where(fn ($q) => $q->where('match_key', $key)->orWhereJsonContains('aliases', $key))->first();
    }

    /** CSV columns, by the names a sheet may give them. */
    private const ALIASES = ['manufacturer' => 'make', 'maker' => 'make', 'type_key' => 'type', 'part number' => 'part_number', 'part' => 'part_number',
        'u_height' => 'rack_height', 'rack height' => 'rack_height', 'height' => 'rack_height', 'typical draw' => 'typical_draw_w', 'typical_draw' => 'typical_draw_w',
        'max draw' => 'max_draw_w', 'max_draw' => 'max_draw_w', 'poe budget' => 'poe_budget_w', 'poe_budget' => 'poe_budget_w', 'datasheet' => 'datasheet_url'];

    private const COLUMNS = ['make', 'model', 'part_number', 'type', 'rack_height', 'typical_draw_w', 'max_draw_w', 'poe_budget_w', 'datasheet_url'];

    /**
     * Device models from a CSV with a header row: make, model and type, plus any of part_number, rack_height,
     * typical_draw_w, max_draw_w, poe_budget_w and datasheet_url. A row naming one of the company's own models updates
     * it; one a shared library already has is skipped; any other adds one. A row that fails is skipped and reported. A file
     * with more rows than the device model cap is refused whole.
     *
     * @return array{added: int, updated: int, skipped: list<string>}
     */
    public function import(?Actor $actor, string $path): array
    {
        Authorize::to($actor, 'assets.create');
        if ($refusal = SpreadsheetRows::refusal($path, 'device_models')) {
            return ['added' => 0, 'updated' => 0, 'skipped' => [$refusal]];
        }
        $tenant = app(Tenancy::class)->tenant();
        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => self::ALIASES[$k = Str::lower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}"))] ?? $k, fgetcsv($handle) ?: []);
        $result = ['added' => 0, 'updated' => 0, 'skipped' => []];

        if (array_diff(['make', 'model', 'type'], $header) !== []) {
            fclose($handle);
            $result['skipped'][] = 'The file needs make, model and type columns in its first row.';

            return $result;
        }

        $makes = collect(DeviceFields::makes())->mapWithKeys(fn ($make) => [ModelMatch::key($make) => $make]);
        $types = collect(DeviceFields::types());
        $line = 1;

        DB::transaction(function () use ($handle, $header, $tenant, $actor, $makes, $types, &$result, &$line) {
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                if ($row === [null] || array_filter($row, filled(...)) === []) {
                    continue;
                }
                $data = array_intersect_key(
                    array_map(fn ($v) => filled($v) ? trim($v) : null, array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null))),
                    array_flip(self::COLUMNS),
                );
                $data['make'] = $makes[ModelMatch::key((string) ($data['make'] ?? ''))] ?? $data['make'];
                $data['type'] = $types->has($data['type'] ?? '') ? $data['type'] : ($types->search(fn ($name) => Str::lower($name) === Str::lower((string) ($data['type'] ?? ''))) ?: $data['type']);

                $validator = Validator::make($data, [
                    'make' => ['required', 'string', Rule::in($makes->values()->all())],
                    'model' => ['required', 'string', 'min:2', 'max:160', 'regex:'.DeviceFields::NAME_PATTERN],
                    'part_number' => ['nullable', 'string', 'max:120', 'regex:'.DeviceFields::NAME_PATTERN],
                    'type' => ['required', Rule::in($types->keys()->all())],
                    'rack_height' => ['nullable', 'numeric', 'min:0', 'max:60', 'multiple_of:0.5'],
                    'typical_draw_w' => ['nullable', 'integer', 'min:0', 'max:20000'],
                    'max_draw_w' => ['nullable', 'integer', 'min:0', 'max:20000'],
                    'poe_budget_w' => ['nullable', 'integer', 'min:0', 'max:10000'],
                    'datasheet_url' => ['nullable', 'url:https', 'max:500', DeviceFields::datasheetRule()],
                ], ['make.in' => 'TekStacks does not know the make :input.']);
                if ($validator->fails()) {
                    $result['skipped'][] = "Row {$line}: ".$validator->errors()->first();

                    continue;
                }

                $attributes = array_filter([
                    'make' => $data['make'], 'model' => $data['model'], 'part_number' => $data['part_number'] ?? null, 'type_key' => $data['type'],
                    'u_height' => isset($data['rack_height']) ? (float) $data['rack_height'] : null,
                    'typical_draw_w' => isset($data['typical_draw_w']) ? (int) $data['typical_draw_w'] : null,
                    'max_draw_w' => isset($data['max_draw_w']) ? (int) $data['max_draw_w'] : null,
                    'poe_budget_w' => isset($data['poe_budget_w']) ? (int) $data['poe_budget_w'] : null,
                    'datasheet_url' => $data['datasheet_url'] ?? null,
                ], fn ($value, $column) => $value !== null || in_array($column, ['make', 'model'], true), ARRAY_FILTER_USE_BOTH);

                try {
                    $existing = $this->existing($attributes['make'], $attributes['model'], $tenant);
                    if ($existing && ! self::editable($existing, $tenant)) {
                        $result['skipped'][] = "Row {$line}: {$existing->label()} is already listed.";
                    } elseif ($existing) {
                        $this->update($actor, $existing, $attributes);
                        $result['updated']++;
                    } else {
                        $this->add($actor, $attributes);
                        $result['added']++;
                    }
                } catch (ValidationException $e) {
                    $result['skipped'][] = "Row {$line}: ".collect($e->errors())->flatten()->first();
                }
            }
        });

        fclose($handle);

        return $result;
    }
}

<?php

namespace App\Catalog;

use App\Assets\TypeSpecs;
use App\Auth\Actor;
use App\Models\DeviceModel;
use App\Models\Manufacturer;
use App\Models\Port;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A company's own device models, the ones its asset form picks from besides any shared library: added and edited.
 * Needs assets.create, as adding equipment does; a null actor is the system. Each change is a new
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

    /**
     * Adds one of the company's own device models.
     *
     * @param  array<string, mixed>  $attributes  the model's columns; any other key is ignored
     *
     * @throws ValidationException when a value is invalid, or the model is already listed
     */
    public function add(?Actor $actor, array $attributes): DeviceModel
    {
        Authorize::to($actor, 'assets.create');
        $tenant = app(Tenancy::class)->tenant();
        app(Library::class)->adding($tenant);
        $attributes = $this->valid($attributes, adding: true);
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

    /**
     * Changes one of the company's own device models.
     *
     * @param  array<string, mixed>  $attributes  the columns to change; any other key is ignored
     *
     * @throws ValidationException when a value is invalid, or another model already has this name
     */
    public function update(?Actor $actor, DeviceModel $entry, array $attributes): DeviceModel
    {
        Authorize::to($actor, 'assets.create');
        $tenant = app(Tenancy::class)->tenant();
        abort_unless(self::editable($entry, $tenant), 403);
        $attributes = $this->valid($attributes, adding: false, typeKey: $entry->type_key);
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

    /**
     * Removes one of the company's own device models, with its versions, for an import undone before anything used it.
     * One sent to a shared library is never removed.
     */
    public function delete(?Actor $actor, DeviceModel $entry): void
    {
        Authorize::to($actor, 'assets.create');
        abort_unless(self::editable($entry, app(Tenancy::class)->tenant()), 403);

        $entry->delete();
    }

    /** The columns a company may set on its own device model. */
    private const EDITABLE = ['make', 'model', 'part_number', 'aliases', 'type_key', 'u_height', 'full_depth', 'poe_budget_w', 'typical_draw_w', 'max_draw_w',
        'datasheet_url', 'port_runs', 'specs'];

    /**
     * The editable columns given, validated and typed for storing.
     *
     * @param  array<string, mixed>  $attributes  the columns given; any other key is dropped
     * @param  bool  $adding  whether make, model and type are required, as they are for a new model
     * @param  ?string  $typeKey  the model's current type, which picks its specs when the columns give no type
     * @return array<string, mixed> the editable columns, typed for storing
     *
     * @throws ValidationException when a value is invalid
     */
    private function valid(array $attributes, bool $adding, ?string $typeKey = null): array
    {
        $attributes = array_map(fn ($value) => $value === '' ? null : $value, array_intersect_key($attributes, array_flip(self::EDITABLE)));
        $required = $adding ? ['required'] : ['sometimes', 'required'];
        $name = ['nullable', 'string', 'regex:'.DeviceFields::NAME_PATTERN];
        $specs = collect(DeviceFields::specFields(array_key_exists('type_key', $attributes) ? $attributes['type_key'] : $typeKey))
            ->mapWithKeys(fn (string $label, string $key) => ["specs.{$key}" => match (true) {
                isset(TypeSpecs::CHOICES[$key]) => ['nullable', Rule::in(array_keys(TypeSpecs::CHOICES[$key]))],
                in_array($key, TypeSpecs::BOOLEANS, true) => ['nullable', 'boolean'],
                isset(TypeSpecs::NUMBERS[$key]) => ['nullable', 'numeric', 'min:'.TypeSpecs::NUMBERS[$key][0], 'max:'.TypeSpecs::NUMBERS[$key][1]],
                default => ['nullable', 'string', 'max:60'],
            }])->all();

        Validator::make($attributes, [
            'make' => [...$required, 'string', Rule::in(array_keys(DeviceFields::makes()))],
            'model' => [...$required, 'string', 'min:2', 'max:160', 'regex:'.DeviceFields::NAME_PATTERN],
            'part_number' => [...$name, 'max:120'],
            'type_key' => [...$required, 'string', Rule::in(array_keys(DeviceFields::types()))],
            'u_height' => ['nullable', 'numeric', 'min:0', 'max:60', 'multiple_of:0.5'],
            'full_depth' => ['nullable', 'boolean'],
            'poe_budget_w' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'typical_draw_w' => ['nullable', 'integer', 'min:0', 'max:20000'],
            'max_draw_w' => ['nullable', 'integer', 'min:0', 'max:20000'],
            'datasheet_url' => ['nullable', 'string', 'url', 'max:500', DeviceFields::datasheetRule()],
            'aliases' => ['nullable', 'array', 'max:10'],
            'aliases.*' => ['string', 'regex:'.DeviceFields::NAME_PATTERN],
            'port_runs' => ['nullable', 'array', 'max:32', fn (string $attribute, $value, Closure $fail) => collect($value)->sum(fn ($r) => (int) ($r['count'] ?? 0)) > DeviceFields::MAX_PORTS
                ? $fail('A device model lists at most '.DeviceFields::MAX_PORTS.' ports.') : null],
            'port_runs.*.count' => ['required', 'integer', 'min:1', 'max:512'],
            'port_runs.*.kind' => ['required', Rule::in(array_keys(Port::KINDS))],
            'port_runs.*.speed' => ['nullable', Rule::in(Port::SPEEDS)],
            'port_runs.*.poe' => ['nullable', Rule::in(array_keys(Port::POE))],
            'specs' => ['nullable', 'array'],
            ...$specs,
        ], [
            'make.in' => 'TekStacks does not know the make :input.',
            'model.regex' => 'Use the name as printed on the equipment: letters and digits, with spaces, dots, dashes, slashes, plus, or brackets.',
        ])->validate();

        foreach (['poe_budget_w', 'typical_draw_w', 'max_draw_w'] as $column) {
            if (isset($attributes[$column])) {
                $attributes[$column] = (int) $attributes[$column];
            }
        }
        if (isset($attributes['u_height'])) {
            $attributes['u_height'] = (float) $attributes['u_height'];
        }
        if (isset($attributes['full_depth'])) {
            $attributes['full_depth'] = (bool) $attributes['full_depth'];
        }
        if (array_key_exists('aliases', $attributes)) {
            $attributes['aliases'] = array_values(array_unique(array_filter(array_map(fn ($a) => ModelMatch::key((string) $a), $attributes['aliases'] ?? []))));
        }
        if (array_key_exists('port_runs', $attributes)) {
            $attributes['port_runs'] = DeviceFields::portRuns($attributes['port_runs']);
        }
        if (array_key_exists('specs', $attributes)) {
            $attributes['specs'] = array_filter(array_intersect_key($attributes['specs'] ?? [], DeviceFields::specFields($attributes['type_key'] ?? $typeKey)),
                fn ($v) => $v !== null && $v !== '') ?: null;
        }

        return $attributes;
    }

    /** The model under this make and model name (or one of its other names) that the company sees, or null. */
    public function existing(string $make, string $model, Tenant $tenant): ?DeviceModel
    {
        $key = ModelMatch::key($model);

        return DeviceModel::query()->visibleTo($tenant)
            ->whereRaw("REGEXP_REPLACE(LOWER(make), '[^a-z0-9]', '') = ?", [ModelMatch::key($make)])
            ->where(fn ($q) => $q->where('match_key', $key)->orWhereJsonContains('aliases', $key))->first();
    }
}

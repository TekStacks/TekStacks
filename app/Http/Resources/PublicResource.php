<?php

namespace App\Http\Resources;

use App\Features\Feature;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Concerns\HasPublicId;
use App\Models\DeviceModel;
use App\Models\FileVersion;
use App\Models\IpAddress;
use App\Models\License;
use App\Models\Port;
use App\Models\RackItem;
use App\Models\Subnet;
use App\Models\Vlan;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\Tenancy;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;

/**
 * The one way a record leaves through the API or the MCP server. Every record carries
 * `id` (its public id), `object`, its fields, `created_at`, `updated_at`, and for a client's record `client`. Related
 * records are `{id, name}` stubs read from relations loaded beforehand (load()), never loaded here. Who did something,
 * when that is a user, is the person's name as plain text (person()), never an id, email, role or stub. Times are UTC
 * ISO 8601, day dates `YYYY-MM-DD`, money the stored decimal string. A field a permission or plan hides is left out
 * with whenCan(). Outside production an integer key or a model in the output throws; in production it is dropped and
 * logged.
 *
 * @property Model $resource
 */
abstract class PublicResource extends JsonResource
{
    /** What a record is called in `object`: `asset`, `employee`. */
    public const OBJECT = '';

    /** Relations the fields read, loaded by load(). Dotted paths load nested ones. */
    public const WITH = [];

    /**
     * Relations an endpoint may expand with ?include=, each rendered by its own resource: relation name to resource
     * class. load() with includes loads them and what their resources read.
     *
     * @var array<string, class-string<PublicResource>>
     */
    public const INCLUDES = [];

    /** Relations the fields count (withCount), loaded by load(). */
    public const COUNTS = [];

    /** Keys holding a company's own free form data (custom fields, specs), which may use any name. */
    private const FREE_FORM = ['specs', 'identifiers', 'custom'];

    /** @return array<string, mixed> */
    abstract protected function fields(Request $request): array;

    /**
     * Loads what the resource reads onto one record or many, so rendering never queries.
     *
     * @template T of Model|EloquentCollection<int, Model>
     *
     * @param  T  $models
     * @param  list<string>  $includes  names from INCLUDES
     * @return T
     */
    public static function load(Model|EloquentCollection $models, array $includes = []): Model|EloquentCollection
    {
        $collection = $models instanceof Model ? new EloquentCollection([$models]) : $models;

        if ($collection->isNotEmpty()) {
            $with = static::WITH;
            if (in_array(BelongsToOrganization::class, class_uses_recursive($collection->first()), true)) {
                $with[] = 'organization';
            }
            $collection->loadMissing($with);

            $counts = array_values(array_filter(static::COUNTS, fn (string $relation) => ! $collection->every(fn (Model $m) => array_key_exists(Str::snake($relation).'_count', $m->getAttributes()))));
            if ($counts !== []) {
                $collection->loadCount($counts);
            }

            static::prepare($collection);

            foreach ($includes as $include) {
                $resource = static::INCLUDES[$include] ?? throw new LogicException(static::class." has no include {$include}.");
                $collection->loadMissing($include);
                $related = $collection->flatMap(fn (Model $m) => collect($m->getRelation($include) ?? [])->all())->values();
                $resource::load(new EloquentCollection($related->all()));
            }
        }

        return $models;
    }

    /** For what a relation cannot load, such as a subnet's parent; set it with setRelation(). */
    protected static function prepare(EloquentCollection $models): void {}

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $model = $this->resource;

        return $this->guard([
            ...(in_array(HasPublicId::class, class_uses_recursive($model), true) ? ['id' => $model->getAttribute('public_id')] : []),
            'object' => static::OBJECT,
            ...(in_array(BelongsToOrganization::class, class_uses_recursive($model), true) ? ['client' => $this->stub('organization')] : []),
            ...$this->fields($request),
            'created_at' => $this->time($model->getAttribute('created_at')),
            'updated_at' => $this->time($model->getAttribute($model->getUpdatedAtColumn() ?? 'updated_at')),
        ]);
    }

    /** A stored time as UTC ISO 8601: `2026-10-16T14:03:00Z`. */
    protected function time(mixed $value): ?string
    {
        return $value === null ? null : ($value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** A day, as stored, with no time zone conversion: `2026-10-16`. */
    protected function date(mixed $value): ?string
    {
        return $value === null ? null : ($value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10));
    }

    protected function enum(?BackedEnum $value): string|int|null
    {
        return $value?->value;
    }

    /**
     * A related record as `{id, name}`, or null when there is none. The relation must have been loaded (a dotted path
     * follows loaded relations), so a missing eager load fails loudly instead of querying once per row.
     *
     * @return array{id: string, name: string|null}|null
     */
    protected function stub(string $relation): ?array
    {
        $related = $this->related($relation);

        return $related === null ? null : self::stubFor($related);
    }

    /**
     * Stubs for a loaded to-many relation.
     *
     * @return list<array{id: string, name: string|null}>
     */
    protected function stubs(string $relation): array
    {
        return collect($this->related($relation) ?? [])->map(fn (Model $m) => self::stubFor($m))->values()->all();
    }

    /**
     * Who did something, when that is a user: their name as plain text, or null when nobody is recorded (a sync, the
     * system). Never an id, email, role or stub: users are not records in the API. A removed user keeps their name, so
     * history still reads right. The relation must have been loaded, as for stub().
     */
    protected function person(string $relation): ?string
    {
        $user = $this->related($relation);

        return $user === null ? null : (string) $user->getAttribute('name');
    }

    /** @return array{id: string, name: string|null} */
    public static function stubFor(Model $model): array
    {
        return ['id' => (string) $model->getAttribute('public_id'), 'name' => self::nameOf($model)];
    }

    /** What a stub calls a record, from its own columns only, so naming one never queries. */
    private static function nameOf(Model $model): ?string
    {
        return match (true) {
            $model instanceof Asset, $model instanceof RackItem => $model->networkName(),
            $model instanceof Vlan, $model instanceof Port, $model instanceof DeviceModel => $model->label(),
            $model instanceof Subnet => trim($model->network.' '.$model->name),
            $model instanceof Circuit => trim($model->kindLabel().' '.($model->circuit_id ?? $model->line_number)),
            $model instanceof IpAddress => $model->address,
            $model instanceof FileVersion => $model->original_name,
            $model instanceof License => $model->relationLoaded('software') ? $model->label() : $model->name,
            default => $model->getAttribute('title') ?? $model->getAttribute('name'),
        };
    }

    /** A count from COUNTS, which load() adds; missing, it fails loudly rather than reading as zero. */
    protected function counted(string $relation): int
    {
        $key = Str::snake($relation).'_count';

        if (! array_key_exists($key, $this->resource->getAttributes())) {
            throw new LogicException(static::class." reads {$key}, which is not loaded. Load it with ".static::class.'::load().');
        }

        return (int) $this->resource->getAttribute($key);
    }

    /** A loaded relation's value, following a dotted path. */
    protected function related(string $path): mixed
    {
        $current = $this->resource;

        foreach (explode('.', $path) as $relation) {
            if ($current === null) {
                return null;
            }
            if (! $current->relationLoaded($relation)) {
                throw new LogicException(static::class." reads {$path}, which is not loaded. Load it with ".static::class.'::load().');
            }
            $current = $current->getRelation($relation);
        }

        return $current;
    }

    /**
     * The value only when the reader holds the permission, and the company's plan the feature when one is named;
     * otherwise the field is left out.
     */
    protected function whenCan(string $permission, mixed $value, Feature|string|null $feature = null): mixed
    {
        return $this->when($this->allows($permission, $feature), $value);
    }

    /**
     * Several fields at once, on the same terms as whenCan().
     *
     * @param  array<string, mixed>|callable(): array<string, mixed>  $fields
     */
    protected function mergeWhenCan(string $permission, array|callable $fields, Feature|string|null $feature = null): mixed
    {
        return $this->mergeWhen($this->allows($permission, $feature), $fields);
    }

    protected function allows(string $permission, Feature|string|null $feature = null): bool
    {
        $actor = app(ActorResolver::class)->actor(request());

        if ($actor === null || ! $actor->can($permission)) {
            return false;
        }

        if ($feature === null) {
            return true;
        }

        $tenancy = app(Tenancy::class);

        return $tenancy->initialized() && $tenancy->tenant()->hasFeature($feature);
    }

    /**
     * Refuses an integer key or a model in the output: any `id` or `*_id` holding an integer, any `*_ids` holding one,
     * or a raw model or time. Outside production that throws; in production the value is dropped and logged.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function guard(array $data): array
    {
        return $this->walk($data, '');
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function walk(array $data, string $path): array
    {
        foreach ($data as $key => $value) {
            $here = ltrim($path.'.'.$key, '.');

            if (is_string($key) && in_array($key, self::FREE_FORM, true)) {
                continue;
            }
            if ($value instanceof JsonResource || $value instanceof MissingValue) {
                continue;
            }
            if ($value instanceof Collection) {
                $value = $data[$key] = $value->all();
            }

            $problem = match (true) {
                $value instanceof Model => 'a model',
                $value instanceof DateTimeInterface => 'an unformatted time',
                is_string($key) && ($key === 'id' || str_ends_with($key, '_id')) && is_int($value) => 'an integer key',
                is_string($key) && str_ends_with($key, '_ids') && is_array($value) && array_filter($value, is_int(...)) !== [] => 'integer keys',
                default => null,
            };

            if ($problem !== null) {
                if (! app()->environment('production')) {
                    throw new LogicException(static::class." would send {$problem} at {$here}.");
                }
                Log::error('A resource tried to send '.$problem.'; it was dropped.', ['resource' => static::class, 'path' => $here]);
                unset($data[$key]);

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->walk($value, $here);
            }
        }

        return $data;
    }
}

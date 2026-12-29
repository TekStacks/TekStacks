<?php

namespace App\Http\Controllers\Api;

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\PublicResource;
use App\Models\ApiToken;
use App\Models\User;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What every API endpoint shares: lists with cursor paging, ?limit=, ?include=
 * and ?updated_since=; records found by public id inside the token's company and client, 404 otherwise; bodies that
 * refuse unknown fields; references to other records resolved to models before a write class is called. Records leave
 * only through their resource.
 */
abstract class ApiController
{
    public const DEFAULT_LIMIT = 25;

    public const MAX_LIMIT = 100;

    /** Who is acting: the company token, or the person behind an assistant. */
    protected function token(Request $request): ApiToken|User
    {
        return AuthenticateApiToken::token($request);
    }

    /**
     * The person, when an assistant acts for one: write classes that keep who did something (a page revision, a file
     * version, a change's done by) record them, as the app does. Null for a company token.
     */
    protected function person(Request $request): ?User
    {
        $actor = $this->token($request);

        return $actor instanceof User ? $actor : null;
    }

    /**
     * A page of a list, by cursor: sorted by public id, `?limit=` (up to 100), `?starting_after=` the last id of the
     * page before to go on, `?ending_before=` the first id of the page after to go back. The answer is `data`,
     * `has_more` (more in the direction of travel) and `links` built from the page's own ids and the same query, so
     * paging names no table, column or integer key and a page never shifts while records change. An id that is not in
     * this list is a 422. ?updated_since= limits it to what changed since, for syncing.
     *
     * @param  class-string<PublicResource>  $resource
     * @param  list<string>  $includes  what ?include= may expand, from the resource's INCLUDES
     * @param  list<string>|null  $expand  the relations to expand, when the endpoint has already read ?include= itself
     */
    protected function list(Request $request, Builder $query, string $resource, array $includes = [], ?array $expand = null): JsonResponse
    {
        $this->validateQuery($request, [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'updated_since' => ['sometimes', 'date'],
            'starting_after' => ['sometimes', 'string', 'max:40', 'prohibits:ending_before'],
            'ending_before' => ['sometimes', 'string', 'max:40'],
        ]);
        $expand ??= $this->includes($request, $includes);

        if ($request->filled('updated_since')) {
            $query->where($query->qualifyColumn($query->getModel()->getUpdatedAtColumn() ?? 'updated_at'), '>=', Carbon::parse($request->query('updated_since'))->utc());
        }

        $column = $query->qualifyColumn('public_id');
        $limit = (int) $request->query('limit', self::DEFAULT_LIMIT);
        $backward = $request->filled('ending_before');
        $from = $backward ? 'ending_before' : ($request->filled('starting_after') ? 'starting_after' : null);
        if ($from !== null) {
            $id = (string) $request->query($from);
            if (! (clone $query)->where($column, $id)->exists()) {
                throw ValidationException::withMessages([$from => ["That {$from} id is not in this list."]]);
            }
            $query->where($column, $backward ? '<' : '>', $id);
        }

        $rows = $query->orderBy($column, $backward ? 'desc' : 'asc')->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);
        if ($backward) {
            $rows = $rows->reverse()->values();
        }
        $resource::load($rows, $expand);

        $link = function (string $key, ?string $id) use ($request): ?string {
            if ($id === null) {
                return null;
            }
            $query = [...array_diff_key($request->query(), ['starting_after' => true, 'ending_before' => true]), $key => $id];

            return $request->url().'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        };
        // Going forward, there is a next page while has_more and a previous one once past the start; going back, the
        // reverse.
        $next = ($backward || $hasMore) && $rows->isNotEmpty() ? $rows->last()->getAttribute('public_id') : null;
        $prev = ($backward ? $hasMore : $from !== null) && $rows->isNotEmpty() ? $rows->first()->getAttribute('public_id') : null;

        return $resource::collection($rows)->additional([
            'has_more' => $hasMore,
            'links' => ['next' => $link('starting_after', $next), 'prev' => $link('ending_before', $prev)],
        ])->response();
    }

    /**
     * One record, with what ?include= expands.
     *
     * @param  class-string<PublicResource>  $resource
     * @param  list<string>  $includes
     */
    protected function one(Request $request, Model $model, string $resource, array $includes = [], int $status = 200): JsonResponse
    {
        $resource::load($model, $this->includes($request, $includes));

        return (new $resource($model))->response()->setStatusCode($status);
    }

    /**
     * A record by public id, as the token sees it: another company's, another client's for a one client token, or one
     * that does not exist are the same 404.
     *
     * @template T of Model
     *
     * @param  class-string<T>|Builder<T>  $model
     * @return T
     */
    protected function find(string|Builder $model, string $publicId): Model
    {
        $query = is_string($model) ? $model::query() : $model;

        return $query->where($query->qualifyColumn('public_id'), $publicId)->firstOrFail();
    }

    /**
     * The names ?include= lists, each one the endpoint offers.
     *
     * @param  list<string>  $offered
     * @return list<string>
     */
    protected function includes(Request $request, array $offered): array
    {
        $asked = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('include', '')))));
        $unknown = array_diff($asked, $offered);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['include' => [$offered === []
                ? 'This endpoint has nothing to include.'
                : 'Include one of: '.implode(', ', $offered).'.']]);
        }

        return array_values(array_unique($asked));
    }

    /**
     * The body's fields, refusing any it does not name: an unknown field is an error, not ignored. `client` is the
     * pipeline's, already applied, and never passed on.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected function body(Request $request, array $fields): array
    {
        $body = $request->request->all();
        unset($body['client']);

        $unknown = array_diff(array_keys($body), $fields);
        if ($unknown !== []) {
            throw ValidationException::withMessages(collect($unknown)->mapWithKeys(fn ($field) => [$field => ['This field is not accepted here.']])->all());
        }

        return $body;
    }

    /** @param  array<string, mixed>  $rules */
    protected function validateQuery(Request $request, array $rules): void
    {
        Validator::make($request->query(), $rules)->validate();
    }

    /**
     * A reference in a body (`"location": "loc_..."`) resolved to its integer key, inside the company and, where the
     * query says, the client. Null stays null; anything not found is refused with the field's name.
     *
     * @param  class-string<Model>|Builder<Model>  $model
     */
    protected function key(string|Builder $model, mixed $publicId, string $field): ?int
    {
        return $this->resolve($model, $publicId, $field)?->getKey();
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>|Builder<T>  $model
     * @return T|null
     */
    protected function resolve(string|Builder $model, mixed $publicId, string $field): ?Model
    {
        if ($publicId === null) {
            return null;
        }
        $query = is_string($model) ? $model::query() : $model;
        $found = is_string($publicId) ? $query->where($query->qualifyColumn('public_id'), $publicId)->first() : null;

        return $found ?? throw ValidationException::withMessages([$field => ["The selected {$field} is invalid."]]);
    }

    /**
     * Before a create of a client's record: an all clients token names the client (`client`), as the app asks for a
     * client before adding one.
     */
    protected function requireClient(): void
    {
        if (app(Tenancy::class)->viewingAllOrganizations()) {
            throw ValidationException::withMessages(['client' => ['Name the client: a token for all clients passes client on a create.']]);
        }
    }

    /** Before a write to a client's record: work in its client, as the app does on that record's page. */
    protected function workIn(Model $model): void
    {
        $tenancy = app(Tenancy::class);
        if ($tenancy->viewingAllOrganizations() && in_array(BelongsToOrganization::class, class_uses_recursive($model), true)) {
            $tenancy->useOrganization($model->organization()->firstOrFail());
        }
    }

    /**
     * The body as a write class takes it: plain fields under the class's names, references resolved to integer keys
     * inside the company and, where the query says, the client. Only the fields sent are passed on.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $fields  the API's name to the class's
     * @param  array<string, array{0: string, 1: class-string<Model>|Builder<Model>}>  $references  the API's name to the class's key and the model it names
     * @return array<string, mixed>
     */
    protected function translate(array $body, array $fields, array $references = []): array
    {
        $data = [];
        foreach ($fields as $field => $column) {
            if (array_key_exists($field, $body)) {
                $data[$column] = $body[$field];
            }
        }
        foreach ($references as $field => [$column, $model]) {
            if (array_key_exists($field, $body)) {
                $data[$column] = $this->key($model instanceof Builder ? clone $model : $model, $body[$field], $field);
            }
        }

        return $data;
    }

    /**
     * The class's field names back to the API's, for named().
     *
     * @param  array<string, string>  $fields
     * @param  array<string, array{0: string, 1: mixed}>  $references
     * @return array<string, string>
     */
    protected static function apiNames(array $fields, array $references = []): array
    {
        return [...array_flip($fields), ...collect($references)->mapWithKeys(fn (array $ref, string $field) => [$ref[0] => $field])->all()];
    }

    /** A ?flag=true query parameter. */
    protected static function flag(Request $request, string $name): bool
    {
        return in_array($request->query($name), ['true', '1'], true);
    }

    /**
     * A write class's validation errors under the API's field names (`asset_type_ids` is `types`).
     *
     * @template T
     *
     * @param  array<string, string>  $names  the class's field to the API's
     * @param  Closure(): T  $write
     * @return T
     */
    protected function named(array $names, Closure $write): mixed
    {
        try {
            return $write();
        } catch (ValidationException $e) {
            $errors = collect($e->errors())->mapWithKeys(function (array $messages, string $key) use ($names) {
                $head = explode('.', $key)[0];

                return [isset($names[$head]) ? $names[$head].substr($key, strlen($head)) : $key => $messages];
            })->all();

            throw ValidationException::withMessages($errors);
        }
    }
}

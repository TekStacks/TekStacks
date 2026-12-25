<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Organization;
use App\Models\SourceConnection;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds, renames and deletes a company's connections to outside sources, and turns their auto-apply on or off. A name is
 * unique among one source's connections, every credential the source names is required, and the client a connection is
 * tied to, if any, is one of the company's. Each needs sources.manage and is logged on the connection, without its
 * credentials. Adding one also needs the plan's outside sources; renaming and deleting do not.
 */
final class SourceConnections
{
    public function __construct(private readonly Sources $sources) {}

    /**
     * @param  array<string, mixed>  $credentials  a value for each credential the source names; any other key is dropped
     * @param  string|null  $client  the public id of the client its records land in, or null to pick one on each record
     *
     * @throws ValidationException when the source needs no connection, or the name, a credential or the client is refused
     */
    public function add(?Actor $actor, string $source, string $name, array $credentials, ?string $client = null): SourceConnection
    {
        Authorize::to($actor, 'sources.manage', Feature::OutsideSources);
        $found = $this->sources->all()[$source] ?? null;
        if ($found === null || ! $found->needsConnection()) {
            throw ValidationException::withMessages(['source' => 'Choose a source that connects with credentials.']);
        }
        $name = trim($name);
        $credentials = array_map(fn ($value) => is_string($value) ? trim($value) : $value, array_intersect_key($credentials, $found->credentials));

        Validator::make(['name' => $name, ...$credentials], [
            'name' => $this->nameRules($source, null),
            ...array_map(fn () => ['required', 'string', 'max:4000'], $found->credentials),
        ], [], $found->credentials)->validate();
        $organization = $client === null ? null : (Organization::query()->where('public_id', $client)->first()
            ?? throw ValidationException::withMessages(['client' => 'Choose one of your clients.']));

        $connection = (new SourceConnection)->forceFill(['source' => $source, 'name' => $name, 'credentials' => $credentials,
            ...($organization === null ? [] : ['organization_id' => $organization->getKey()])]);
        $connection->save();

        return $connection;
    }

    /** @throws ValidationException when the name is empty, too long or another connection of the source has it */
    public function rename(?Actor $actor, SourceConnection $connection, string $name): void
    {
        Authorize::to($actor, 'sources.manage');
        $name = trim($name);

        Validator::make(['name' => $name], ['name' => $this->nameRules($connection->source, $connection)])->validate();

        $connection->forceFill(['name' => $name])->save();
    }

    /** Turns on or off whether what the connection sends is applied as it arrives, with no one reviewing it. */
    public function autoApply(?Actor $actor, SourceConnection $connection, bool $on): void
    {
        Authorize::to($actor, 'sources.manage');

        $connection->forceFill(['auto_apply' => $on])->save();
    }

    /**
     * Deletes the connection, and its credentials with it, and drops the updates it sent that are still waiting, each
     * logged. What it applied, and the records it brought in, stay.
     */
    public function delete(?Actor $actor, SourceConnection $connection): void
    {
        Authorize::to($actor, 'sources.manage');

        DB::transaction(function () use ($connection) {
            $pending = $connection->pendingUpdates()->lockForUpdate()->get();
            Audit::recordMany('incoming_update', 'dropped', $pending, ['source' => $connection->source, 'connection' => $connection->name]);
            $connection->pendingUpdates()->whereKey($pending->modelKeys())->delete();
            $connection->delete();
        });
    }

    /** @return list<mixed> */
    private function nameRules(string $source, ?SourceConnection $except): array
    {
        $label = $this->sources->all()[$source]->name ?? $source;

        return ['required', 'string', 'max:100', fn (string $attribute, mixed $value, \Closure $fail) => SourceConnection::query()
            ->where('source', $source)->where('name', $value)->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))->exists()
            && $fail("{$label} already has a connection named {$value}.")];
    }
}

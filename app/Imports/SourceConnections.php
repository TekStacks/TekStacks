<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Jobs\SyncSourceConnection;
use App\Models\Organization;
use App\Models\SourceConnection;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Adds, renames and deletes a company's connections to outside sources, gives one saved without a client its client, and turns their auto-apply on or off. A name is
 * unique among one source's connections, every credential the source names is required (one with fixed choices must be
 * one of them), and in a company that manages clients a connection belongs to one of them. Each needs sources.manage and
 * is logged on the connection, without its credentials. Adding one also needs the plan's outside sources, and the
 * feature the source's records need if it names one; renaming and deleting do not. A source with an adapter has the credentials tested before the connection is added, and one the
 * provider refuses is not added.
 */
final class SourceConnections
{
    public function __construct(private readonly Sources $sources) {}

    /**
     * @param  array<string, mixed>  $credentials  a value for each credential the source names; any other key is dropped
     * @param  string|null  $client  the public id of the client its records land in, needed in a company that manages clients
     *
     * @throws ValidationException when the source needs no connection, the name, a credential or the client is refused, or
     *                             the provider refuses the credentials or cannot be reached to test them
     */
    public function add(?Actor $actor, string $source, string $name, array $credentials, ?string $client = null): SourceConnection
    {
        Authorize::to($actor, 'sources.manage', Feature::OutsideSources);
        $found = $this->sources->all()[$source] ?? null;
        if ($found === null || ! $found->needsConnection()) {
            throw ValidationException::withMessages(['source' => 'Choose a source that connects with credentials.']);
        }
        Authorize::to($actor, 'sources.manage', $found->feature);
        $name = trim($name);
        $credentials = array_map(fn ($value) => is_string($value) ? trim($value) : $value, array_intersect_key($credentials, $found->credentials));

        Validator::make(['name' => $name, ...$credentials], [
            'name' => $this->nameRules($source, null),
            ...array_map(fn () => ['required', 'string', 'max:4000'], $found->credentials),
            ...array_map(fn (array $choices) => ['required', 'string', Rule::in(array_keys($choices))], array_intersect_key($found->choices, $found->credentials)),
        ], [], $found->credentials)->validate();
        $organization = match (true) {
            filled($client) => self::client($client),
            app(Tenancy::class)->tenant()->managesClients() => throw ValidationException::withMessages(['client' => 'Pick the client its records land in.']),
            default => null,
        };
        if ($found->adapter !== null) {
            $this->test($found, $credentials);
        }

        $connection = (new SourceConnection)->forceFill(['source' => $source, 'name' => $name, 'credentials' => $credentials,
            ...($organization === null ? [] : ['organization_id' => $organization->getKey()])]);
        $connection->save();

        return $connection;
    }

    /**
     * Gives a connection saved without a client the one its records land in, for good, and moves the updates it left
     * waiting there, still waiting.
     *
     * @param  string  $client  the client's public id
     *
     * @throws ValidationException when the connection needs no client, or it is not one of the company's
     */
    public function pickClient(?Actor $actor, SourceConnection $connection, string $client): void
    {
        Authorize::to($actor, 'sources.manage');
        $organization = self::client($client);

        DB::transaction(function () use ($connection, $organization) {
            $locked = SourceConnection::query()->whereKey($connection->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->needsClient()) {
                throw ValidationException::withMessages(['client' => $locked->organization === null ? 'Your company does not manage clients.'
                    : "{$locked->name} already belongs to {$locked->organization->name}. Add another connection for another client."]);
            }
            $locked->forceFill(['organization_id' => $organization->getKey()])->save();
            app(MoveWaitingUpdates::class)($locked, $organization);
        });
    }

    /** @throws ValidationException when it is not one of the company's clients */
    private static function client(string $publicId): Organization
    {
        return Organization::query()->where('public_id', $publicId)->first()
            ?? throw ValidationException::withMessages(['client' => 'Choose one of your clients.']);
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
     * Queues a sync of the connection, logged, and marks it as syncing until the sync ends. Needs the plan's outside
     * sources too, and the feature the source's records need if it names one.
     *
     * @throws ValidationException when its source has no adapter, it has no client yet, or a sync of it is already queued or running
     */
    public function syncNow(?Actor $actor, SourceConnection $connection): void
    {
        Authorize::to($actor, 'sources.manage', Feature::OutsideSources);
        $source = $this->sources->all()[$connection->source] ?? null;
        if ($source?->adapter === null) {
            throw ValidationException::withMessages(['connection' => "{$connection->name} is sent its records and cannot be synced from here."]);
        }
        Authorize::to($actor, 'sources.manage', $source->feature);
        if ($connection->needsClient()) {
            throw ValidationException::withMessages(['connection' => $connection->needsClientReason()]);
        }
        // Claims the connection in one statement, so a second press while a sync is queued or running is refused.
        $claimed = SourceConnection::query()->whereKey($connection->getKey())
            ->where(fn ($query) => $query->whereNull('sync_started_at')->orWhere('sync_started_at', '<=', now()->subMinutes(SourceConnection::SYNC_TIMEOUT_MINUTES)))
            ->update(['sync_started_at' => now()]);
        if ($claimed === 0) {
            throw ValidationException::withMessages(['connection' => "{$connection->name} is already syncing."]);
        }

        Audit::record('source_connection', 'sync_requested', $connection, ['source' => $connection->source]);
        SyncSourceConnection::dispatch($connection->getKey());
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

    /**
     * Tests the credentials with the source's adapter. The provider's reason is shown with every typed credential in
     * it hidden, and a provider that cannot be reached is refused without its own words, which may carry a credential.
     *
     * @param  array<string, string>  $credentials
     *
     * @throws ValidationException when the provider refuses the credentials or cannot be reached
     */
    private function test(Source $source, array $credentials): void
    {
        $field = array_key_last($source->credentials);
        try {
            $reason = $source->adapter->test($credentials);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => "{$source->name} could not be reached to test these credentials. Try again."]);
        }
        if ($reason !== null) {
            $hidden = str_replace($source->hidden($credentials), '[hidden]', $reason);

            throw ValidationException::withMessages([$field => "{$source->name} refused these credentials. {$hidden}"]);
        }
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

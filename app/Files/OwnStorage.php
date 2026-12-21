<?php

namespace App\Files;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\FileVersion;
use App\Models\StorageConnection;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The company's own storage for new uploads: connect a bucket, turn it on or off, and remove the connection. Each needs
 * settings.manage; connecting and turning on need the plan's own storage. Turning it off and removing do not, so a
 * company that changed plans can still go back to TekStacks storage.
 */
final class OwnStorage
{
    public function __construct(private readonly FileStorage $storage) {}

    /**
     * Connects a bucket, or changes the connection, once a test write to it works. Keys left blank keep the saved ones,
     * unless the provider changes. A missing key comes back on keys, a bucket that does not work on bucket.
     *
     * @param  array<string, mixed>  $data  bucket, prefix, access_key, secret_key, and the provider's own fields
     */
    public function connect(?Actor $actor, string $provider, array $data): StorageConnection
    {
        Authorize::to($actor, 'settings.manage', Feature::OwnStorage);
        if (! StorageProviders::exists($provider)) {
            throw ValidationException::withMessages(['provider' => 'Choose one of the listed services.']);
        }
        Validator::make($data, [
            'bucket' => ['required', 'string', 'max:255'], 'prefix' => ['nullable', 'string', 'max:255'],
            'access_key' => ['nullable', 'string', 'max:255'], 'secret_key' => ['nullable', 'string', 'max:255'],
            'account_id' => [$provider === 'r2' ? 'required' : 'nullable', 'regex:/^[a-f0-9]{32}$/i'],
            'region' => match (true) {
                StorageProviders::regions($provider) !== [] => ['required', 'string', Rule::in(array_keys(StorageProviders::regions($provider)))],
                $provider === 'b2' => ['required', 'string', 'regex:/^[a-z]+-[a-z]+-\d{3}$/i'],
                default => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/i'],
            },
        ])->validate();

        $connection = $this->storage->connection(app(Tenancy::class)->tenant()) ?? new StorageConnection;
        $switching = $connection->exists && $connection->provider !== $provider;
        $connection->fill([...StorageProviders::resolve($provider, $data), 'provider' => $provider,
            'bucket' => trim($data['bucket']), 'prefix' => $data['prefix'] ?? null]);
        foreach (['access_key', 'secret_key'] as $key) {
            if (filled($data[$key] ?? null)) {
                $connection->{$key} = trim($data[$key]);
            } elseif ($switching || ! $connection->exists) {
                throw ValidationException::withMessages(['keys' => 'Enter the keys for '.StorageProviders::name($provider).'.']);
            }
        }

        if ($problem = $this->storage->check($connection)) {
            throw ValidationException::withMessages(['bucket' => $problem]);
        }

        $connection->forceFill(['verified_at' => now(), 'is_enabled' => true])->save();

        return $connection;
    }

    /** New uploads go to the bucket, or to TekStacks storage again. Files already stored stay where they are. */
    public function turn(?Actor $actor, StorageConnection $connection, bool $on): void
    {
        Authorize::to($actor, 'settings.manage', $on ? Feature::OwnStorage : null);

        $connection->forceFill(['is_enabled' => $on])->save();
    }

    /** Deletes the keys from TekStacks; nothing in the bucket is touched. Only once no file is stored there. */
    public function remove(?Actor $actor, StorageConnection $connection): void
    {
        Authorize::to($actor, 'settings.manage');
        if (FileVersion::where('storage', FileStorage::OWN)->exists()) {
            throw new Conflict('Files are stored in this bucket, so the connection stays.');
        }

        $connection->delete();
    }
}

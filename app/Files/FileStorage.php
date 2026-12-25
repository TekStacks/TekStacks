<?php

namespace App\Files;

use App\Features\Feature;
use App\Models\StorageConnection;
use App\Models\Tenant;
use App\Support\OutboundFailure;
use App\Support\PublicAddress;
use App\Tenancy\TenantScope;
use Aws\Exception\AwsException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Where a company's files live: the platform's private `attachments` disk, or the company's own storage once it
 * connects one. Each version records which, so files stay readable wherever newer uploads go.
 */
class FileStorage
{
    public const PLATFORM = 'platform';

    public const OWN = 'own';

    /** Where a new upload goes: the company's own storage when its plan allows it and it is connected and on. */
    public function target(Tenant $tenant): string
    {
        $connection = $this->connection($tenant);

        return $tenant->hasFeature(Feature::OwnStorage) && $connection?->is_enabled && $connection->verified_at ? self::OWN : self::PLATFORM;
    }

    /** Files already in a company's own storage stay readable as long as the connection exists, plan or not. */
    public function disk(string $storage, Tenant $tenant): Filesystem
    {
        if ($storage !== self::OWN) {
            return Storage::disk('attachments');
        }

        $connection = $this->connection($tenant) ?? abort(404, 'This file is in storage that is no longer connected.');
        if ($problem = $this->endpointProblem($connection)) {
            abort(409, $problem);
        }

        return $this->build($connection);
    }

    public function connection(Tenant $tenant): ?StorageConnection
    {
        return StorageConnection::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->getKey())->first();
    }

    /**
     * A custom endpoint (another S3 compatible service) must be https on the usual port and reach only public
     * addresses; checked on every use, not only when saved, because what a name resolves to can change.
     */
    public function endpointProblem(StorageConnection $connection): ?string
    {
        $pins = $this->pins($connection);

        return is_string($pins) ? $pins : null;
    }

    /**
     * The disk for a connection. A custom endpoint is checked again here and each host is held to the address that
     * check found, so the connection never reaches an address that was not checked. Tests swap this for a fake.
     */
    public function build(StorageConnection $connection): Filesystem
    {
        $pins = $this->pins($connection);
        if (is_string($pins)) {
            abort(409, $pins);
        }

        return Storage::build($connection->diskConfig($pins));
    }

    /**
     * The CURLOPT_RESOLVE entries for a custom endpoint's hosts, each the first public address it resolved to, or what
     * is wrong with the endpoint in words.
     *
     * @return list<string>|string
     */
    private function pins(StorageConnection $connection): array|string
    {
        if ($connection->provider !== StorageProviders::CUSTOM) {
            return [];   // the named services' endpoints are built from a fixed pattern
        }
        $url = parse_url((string) $connection->endpoint);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https' || ! isset($url['host']) || ! in_array($url['port'] ?? 443, [443], true)) {
            return 'The endpoint must be an https address on the standard port.';
        }

        // Without path style, requests to a named host go to bucket.host, a name the company also controls, so that is
        // checked too. An address given as an IP is always reached by path.
        $host = strtolower(trim($url['host'], '[]'));
        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $virtual = ! $connection->path_style && filled($connection->bucket) && ! $isIp;
        $pins = [];
        foreach (array_filter([$host, $virtual ? strtolower($connection->bucket).'.'.$host : null]) as $name) {
            $addresses = app(HostResolver::class)->addresses($name);
            if ($addresses === [] || array_filter($addresses, fn (string $ip) => ! PublicAddress::isPublicIp($ip)) !== []) {
                return 'The endpoint must be a public internet address.';
            }
            if (! $isIp) {
                $pins[] = $name.':443:'.(str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0]);
            }
        }

        return $pins;
    }

    /**
     * Writes, reads back and deletes a small file, so a connection is only saved once it works.
     * Returns null when it works, or what went wrong in words.
     */
    public function check(StorageConnection $connection): ?string
    {
        if ($problem = $this->endpointProblem($connection)) {
            return $problem;
        }
        $probe = '.tekstacks-check-'.Str::random(12);

        try {
            $disk = $this->build($connection);
            $disk->put($probe, 'TekStacks storage check');
            $read = $disk->get($probe);
            $disk->delete($probe);
        } catch (Throwable $e) {
            // The service's own error code helps (AccessDenied, NoSuchBucket); a network error's text would
            // describe whatever answered, so it is not shown.
            $code = $e instanceof AwsException ? $e->getAwsErrorCode() : null;
            OutboundFailure::log('Storage check failed', $e, ['provider' => $connection->provider, 'bucket' => $connection->bucket], [$connection->secret_key]);

            return 'TekStacks could not use the bucket'.($code ? " ({$code})" : '').'. Check the endpoint, bucket name and keys.';
        }

        if ($read !== 'TekStacks storage check') {
            $problem = 'The bucket accepted a file but returned something different.';
            Log::warning('Storage check failed', ['provider' => $connection->provider, 'bucket' => $connection->bucket, 'error' => $problem]);

            return $problem;
        }

        return null;
    }
}

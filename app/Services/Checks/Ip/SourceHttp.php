<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;
use App\Services\Checks\Registry\PublicHttp;
use App\Services\Checks\Registry\RefusedHost;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/** Requests to the public services an IP lookup reads, each failure worded for the page with the service's name. */
class SourceHttp
{
    /** Seconds to wait on a service's answer. */
    public const TIMEOUT = 10;

    public function __construct(private readonly PublicHttp $http) {}

    /**
     * The service's answer, whatever its status.
     *
     * @param  string  $service  the service's name, as the page shows it
     * @param  array<string, string|int>  $query
     * @param  array{0: string, 1: string}|null  $basicAuth  the account to send, for a service that needs one
     *
     * @throws CheckFailed when the service was not asked or did not answer
     */
    public function get(string $service, string $url, array $query = [], string $accept = 'application/json', int $timeout = self::TIMEOUT, ?array $basicAuth = null): Response
    {
        try {
            return $this->http->get($url, $query, $accept, $timeout, $basicAuth);
        } catch (RefusedHost $e) {
            throw new CheckFailed("{$service} was not asked: {$e->host} has no public address.", $e);
        } catch (ConnectionException $e) {
            throw new CheckFailed("{$service} did not answer. Try again in a few minutes.", $e);
        }
    }

    /**
     * The JSON object of a successful answer.
     *
     * @param  array<string, string|int>  $query
     * @return array<mixed>
     *
     * @throws CheckFailed when the service was not asked, did not answer or answered with an error
     */
    public function json(string $service, string $url, array $query = []): array
    {
        return self::decoded($service, $this->get($service, $url, $query));
    }

    /**
     * The body of a successful answer.
     *
     * @throws CheckFailed when the service was not asked, did not answer or answered with an error
     */
    public function body(string $service, string $url, int $timeout = self::TIMEOUT): string
    {
        $response = $this->get($service, $url, accept: '*/*', timeout: $timeout);
        if (! $response->successful()) {
            throw self::error($service, $response);
        }

        return $response->body();
    }

    /**
     * The JSON object of an answer that succeeded.
     *
     * @return array<mixed>
     *
     * @throws CheckFailed when it answered with an error or not with a JSON object
     */
    public static function decoded(string $service, Response $response): array
    {
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            throw self::error($service, $response);
        }

        return $json;
    }

    /** The failure of a service that answered with an error. */
    private static function error(string $service, Response $response): CheckFailed
    {
        return new CheckFailed("{$service} answered with an error ({$response->status()}). Try again in a few minutes.", $response);
    }
}

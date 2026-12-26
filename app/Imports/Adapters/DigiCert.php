<?php

namespace App\Imports\Adapters;

use App\Imports\Adapter;
use App\Imports\Incomplete;
use App\Imports\TryLater;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads a DigiCert CertCentral account with a connection's API key, on the US or Europe host its region names. It only
 * reads, so a View Only key is enough. A key DigiCert answers with 401 or 403 is refused with DigiCert's reason. A sync
 * proposes each issued certificate order that was not renewed, expired ones included, as an SSL certificate service,
 * reading the orders a page at a time. DigiCert's too many requests asks to try later.
 */
final class DigiCert implements Adapter
{
    /** The Services API host of each region. */
    public const HOSTS = ['us' => 'https://www.digicert.com/services/v2', 'eu' => 'https://certcentral.digicert.eu/services/v2'];

    /** How long to wait when DigiCert asks to slow down and does not say, as its limits are counted over 3 minutes. */
    private const WAIT_SECONDS = 180;

    /** How many orders each page asks for. */
    private const PAGE = 1000;

    /** The order statuses of an issued certificate, one being reissued or past its expiry included. */
    private const ISSUED = ['issued', 'reissue_pending', 'expired'];

    /** The service term of each number of years an order is valid for. */
    private const TERMS = [1 => 'year', 2 => '2_years', 3 => '3_years'];

    public function recordTypes(): array
    {
        return ['services'];
    }

    public function syncInterval(): int
    {
        return 24;
    }

    public function updatesOnly(): bool
    {
        return false;
    }

    public function test(array $credentials): ?string
    {
        $response = $this->client($credentials)->get('user/me');
        if (in_array($response->status(), [401, 403], true)) {
            return (self::reason($response) ?? 'DigiCert did not accept the API key.').' Check the API key and the region your account uses.';
        }
        if (! $response->successful()) {
            throw new RuntimeException('DigiCert answered '.$response->status().'.');
        }

        return null;
    }

    public function fetch(array $credentials, string $recordType): iterable
    {
        $client = $this->client($credentials);
        $offset = 0;
        do {
            $response = $client->get('order/certificate', ['filters' => ['is_renewed' => 0], 'limit' => self::PAGE, 'offset' => $offset]);
            if ($response->status() === 429) {
                $wait = $response->header('Retry-After');
                throw new TryLater(is_numeric($wait) && (int) $wait > 0 ? (int) $wait : self::WAIT_SECONDS);
            }
            if (! $response->successful()) {
                $reason = 'DigiCert answered '.$response->status().(self::reason($response) === null ? '.' : ': '.self::reason($response));
                throw $offset === 0 ? new RuntimeException($reason) : new Incomplete($reason);
            }
            $orders = $response->json('orders');
            if (! is_array($orders)) {
                throw $offset === 0 ? new RuntimeException('DigiCert sent a list of orders that could not be read.') : new Incomplete('DigiCert sent a list of orders that could not be read.');
            }
            foreach ($orders as $order) {
                $row = is_array($order) ? self::row($order) : null;
                if ($row !== null) {
                    yield (string) $order['id'] => $row;
                }
            }
            $offset += count($orders);
        } while ($orders !== [] && $offset < (int) $response->json('page.total', 0));
    }

    /**
     * The service an order proposes, or null for one whose certificate was never issued, was revoked or canceled, or was renewed.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, ?string>|null
     */
    private static function row(array $order): ?array
    {
        $name = $order['certificate']['common_name'] ?? null;
        if (! in_array($order['status'] ?? null, self::ISSUED, true) || ($order['is_renewed'] ?? false) || ! isset($order['id']) || ! is_string($name) || $name === '') {
            return null;
        }

        return ['name' => $name, 'kind' => 'certificate', 'vendor' => 'DigiCert', 'reference' => (string) $order['id'],
            'expires_on' => $order['certificate']['valid_till'] ?? null, 'term' => self::TERMS[$order['validity_years'] ?? null] ?? null, 'status' => 'active'];
    }

    /**
     * A request to the region's host, signed with the key.
     *
     * @param  array<string, string>  $credentials
     */
    private function client(array $credentials): PendingRequest
    {
        $host = self::HOSTS[$credentials['region'] ?? ''] ?? throw new RuntimeException('The connection names no DigiCert region.');

        return Http::baseUrl($host)->withHeaders(['X-DC-DEVKEY' => $credentials['api_key'] ?? ''])->acceptJson()->timeout(30);
    }

    /** The first error message DigiCert's reply gives, or null when it gives none. */
    private static function reason(Response $response): ?string
    {
        $message = $response->json('errors.0.message');

        return is_string($message) && trim($message) !== '' ? trim($message) : null;
    }
}

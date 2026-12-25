<?php

namespace App\Support\Dns;

use App\Support\PublicAddress;
use Closure;
use NetDNS2\Exception;
use NetDNS2\Packet\Response;
use NetDNS2\Resolver;
use NetDNS2\RR;
use Throwable;

/**
 * Asks one server at a time with NetDNS2, never the system resolver, so an answer is exactly what that server says. A
 * server at a private or reserved address is refused before anything is sent.
 */
class NetDns2Probe implements DnsProbe
{
    public const REFUSED = 'private or reserved, not contacted';

    /** Shown in place of an unexpected error's text, which can name a file on the server. */
    public const FAILED = 'lookup failed';

    /** @var Closure(array<string, mixed>): Resolver */
    private readonly Closure $resolver;

    /** @param  (Closure(array<string, mixed>): Resolver)|null  $resolver  builds the resolver from its options */
    public function __construct(private readonly float $timeoutSeconds = 2.0, ?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? fn (array $options) => new Resolver($options);
    }

    public function ask(string $server, string $name, string $type, bool $recurse = false): DnsAnswer
    {
        if (! PublicAddress::isPublicIp($server)) {
            return DnsAnswer::unreachable(self::REFUSED);
        }

        try {
            $resolver = ($this->resolver)(['nameservers' => [$server], 'timeout' => $this->timeoutSeconds, 'recurse' => $recurse]);

            return $this->answer($resolver->query($name, $type));
        } catch (Exception $exception) {
            $response = $exception->getResponse();

            return $response === null ? DnsAnswer::unreachable(self::plain($exception->getMessage()), $exception->getMessage()) : $this->answer($response);
        } catch (Throwable $exception) {
            report($exception);

            return DnsAnswer::unreachable(self::FAILED, self::FAILED);
        }
    }

    /** The client's reason for no answer, in words a person reads. */
    private static function plain(string $reason): string
    {
        return preg_match('/time(d)? ?out/i', $reason) ? 'did not answer in time' : 'could not be reached';
    }

    private function answer(Response $response): DnsAnswer
    {
        return new DnsAnswer(
            $response->header->rcode->name,
            $response->header->aa === 1,
            $response->header->ra === 1,
            $this->records($response->answer),
            $this->records($response->authority),
            $this->records($response->additional),
        );
    }

    /**
     * @param  array<int, RR>  $records
     * @return list<array{name: string, type: string, ttl: int, value: string, data: array<string, mixed>}>
     */
    private function records(array $records): array
    {
        $rows = [];
        foreach ($records as $record) {
            $type = $record->type->label();
            if ($type === 'OPT') {
                continue;
            }

            $rows[] = [
                'name' => strtolower(rtrim((string) $record->name, '.')),
                'type' => $type,
                'ttl' => $record->ttl,
                'value' => explode(' ', (string) $record, 5)[4] ?? '',
                'data' => $this->fields($type, $record),
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> the parsed fields the checks read, by record type */
    private function fields(string $type, RR $record): array
    {
        $host = fn (mixed $value) => strtolower(rtrim((string) $value, '.'));

        return match ($type) {
            'A', 'AAAA' => ['address' => (string) $record->address],
            'NS' => ['host' => $host($record->nsdname)],
            'CNAME' => ['target' => $host($record->cname)],
            'PTR' => ['host' => $host($record->ptrdname)],
            'MX' => ['preference' => $record->preference, 'host' => $host($record->exchange)],
            'TXT' => ['text' => implode('', array_map(fn ($part) => $part->value(), $record->text))],
            'SOA' => [
                'mname' => $host($record->mname),
                'rname' => $host($record->rname),
                'serial' => $record->serial,
                'refresh' => $record->refresh,
                'retry' => $record->retry,
                'expire' => $record->expire,
                'minimum' => $record->minimum,
            ],
            'DS' => ['key_tag' => $record->keytag, 'algorithm' => $record->algorithm->value],
            'DNSKEY' => ['algorithm' => $record->algorithm->value, 'key_tag' => $this->keyTag($record->rdata)],
            default => [],
        };
    }

    /** The key tag a DS record points at, computed from the DNSKEY's data as RFC 4034 appendix B describes. */
    private function keyTag(string $rdata): ?int
    {
        if (strlen($rdata) < 4) {
            return null;
        }

        $sum = 0;
        for ($i = 0, $length = strlen($rdata); $i < $length; $i++) {
            $sum += ($i & 1) ? ord($rdata[$i]) : ord($rdata[$i]) << 8;
        }
        $sum += ($sum >> 16) & 0xFFFF;

        return $sum & 0xFFFF;
    }
}

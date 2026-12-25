<?php

namespace App\Files;

use App\Support\OutboundFailure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Fetches an image from an address an assistant or an integration gave: an assistant cannot send image bytes, but it
 * can pass the address of an image it found on a web page. The fetch is made server side, so it must never reach
 * anything but the public internet: https on the standard port only, every address the host resolves to must be public
 * (no private, loopback, link local, CGNAT, reserved or cloud metadata range), the connection is pinned to the address
 * that was checked, each redirect is checked again (at most three), only image types are kept, the size is capped and
 * the timeouts are short. The bytes then go through RecordPhotos like any photo.
 */
class RemoteImage
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const MAX_REDIRECTS = 3;

    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif'];

    /** Never reached, whatever DNS says: RFC 6890's special purpose ranges and the cloud metadata addresses. */
    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16',
        'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    public function __construct(private readonly HostResolver $resolver) {}

    /**
     * The image at $url, in a temporary file the caller removes.
     *
     * @throws ValidationException
     */
    public function fetch(string $url): UploadedFile
    {
        $current = trim($url);
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $address] = $this->check($current);
            $tooLarge = false;
            try {
                // Buffered, not streamed: a streamed request would leave curl for PHP's stream handler and lose the
                // pin.
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => [$host.':443:'.(str_contains($address, ':') ? '['.$address.']' : $address)]],
                    'on_headers' => function (ResponseInterface $headers) use (&$tooLarge) {
                        if ((int) $headers->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                            $tooLarge = true;
                            throw new RuntimeException('Too large.');
                        }
                    },
                    'progress' => function ($total, $downloaded) use (&$tooLarge) {
                        if ($downloaded > self::MAX_BYTES) {
                            $tooLarge = true;
                            throw new RuntimeException('Too large.');
                        }
                    },
                ])->connectTimeout(3)->timeout(10)->withHeaders(['Accept' => implode(', ', self::TYPES)])
                    ->withUserAgent('TekStacks image fetch')->get($current);
            } catch (Throwable $e) {
                if ($tooLarge) {
                    throw self::refused($host, self::tooLarge());
                }
                OutboundFailure::log('Image fetch failed', $e, ['host' => $host]);

                throw self::refuse('That address could not be reached in time.');
            }

            if ($response->redirect()) {
                $next = (string) $response->header('Location');
                if ($next === '') {
                    throw self::refused($host, self::refuse('That address redirects nowhere.'));
                }
                $current = self::absolute($current, $next);

                continue;
            }

            if (! $response->successful()) {
                OutboundFailure::log('Image fetch failed', $response, ['host' => $host]);

                throw self::refuse('That address answered '.$response->status().', not an image.');
            }

            return $this->keep($response->toPsrResponse(), (string) $response->header('Content-Type'), $host);
        }

        throw self::refused($host, self::refuse('That address redirects too many times.'));
    }

    /**
     * The host and the public address to connect to, or a refusal.
     *
     * @return array{0: string, 1: string}
     */
    public function check(string $url): array
    {
        $parts = parse_url($url);
        throw_if($parts === false || ! isset($parts['scheme'], $parts['host']), self::refuse('That is not a web address.'));
        throw_if(strtolower($parts['scheme']) !== 'https', self::refuse('Only https addresses are fetched.'));
        throw_if(isset($parts['user']) || isset($parts['pass']), self::refuse('An address with a user name or password is not fetched.'));
        throw_if(isset($parts['port']) && (int) $parts['port'] !== 443, self::refuse('Only the standard https port is fetched.'));

        $host = strtolower(trim($parts['host'], '[]'));
        $addresses = $this->resolver->addresses($host);
        throw_if($addresses === [], self::refuse('That address could not be found.'));
        foreach ($addresses as $address) {
            throw_unless(self::isPublic($address), self::refuse('That address is not on the public internet.'));
        }

        return [$host, $addresses[0]];
    }

    public static function isPublic(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP) !== false && ! IpUtils::checkIp($address, self::BLOCKED);
    }

    /**
     * The body, up to the cap, as an upload for RecordPhotos, once its type is an image's by both header and bytes. The
     * caller removes the temporary file.
     */
    private function keep(ResponseInterface $response, string $declared, string $host): UploadedFile
    {
        $declared = strtolower(trim(explode(';', $declared)[0]));
        if (! in_array($declared, self::TYPES, true)) {
            throw self::refused($host, self::notAnImage());
        }
        $length = $response->getHeaderLine('Content-Length');
        if ($length !== '' && (int) $length > self::MAX_BYTES) {
            throw self::refused($host, self::tooLarge());
        }

        $body = $response->getBody();
        $bytes = '';
        try {
            while (! $body->eof()) {
                $bytes .= $body->read(65536);
                if (strlen($bytes) > self::MAX_BYTES) {
                    throw self::refused($host, self::tooLarge());
                }
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            OutboundFailure::log('Image fetch failed', $e, ['host' => $host]);

            throw self::refuse('That image could not be downloaded.');
        } finally {
            $body->close();
        }

        $sniffed = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if (! in_array($sniffed, self::TYPES, true)) {
            throw self::refused($host, self::notAnImage());
        }

        $temp = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($temp, $bytes);

        return new UploadedFile($temp, 'image', $sniffed, null, true);
    }

    /** A redirect's Location against the address it came from. */
    private static function absolute(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $path = $parts['path'] ?? '/';

        return $origin.substr($path, 0, (int) strrpos($path, '/') + 1).$location;
    }

    private static function notAnImage(): ValidationException
    {
        return self::refuse('That address is not an image (JPEG, PNG, WebP, GIF or HEIC).');
    }

    /** Logs a reply refused after the host answered, with the host and the reason, then returns the refusal. */
    private static function refused(string $host, ValidationException $refusal): ValidationException
    {
        Log::warning('Image fetch failed', ['host' => $host, 'reason' => $refusal->errors()['url'][0]]);

        return $refusal;
    }

    private static function tooLarge(): ValidationException
    {
        return self::refuse('That image is larger than '.(self::MAX_BYTES / 1024 / 1024).' MB.');
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['url' => $message]);
    }
}

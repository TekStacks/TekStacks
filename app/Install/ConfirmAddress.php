<?php

namespace App\Install;

use App\Audit\Audit;
use App\Support\EnvFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Checks no permission: only a browser the install token unlocked may reach it. */
class ConfirmAddress
{
    public const KEYS = ['APP_URL', 'TEKSTACKS_TLS'];

    public private(set) bool $restarting = false;

    private const HTTPS_ORIGIN = '/\Ahttps:\/\/(?<host>(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?|\[[0-9a-f:.]+\])(?::(?<port>[0-9]{1,5}))?\z/i';

    /**
     * @param  array<string, mixed>  $input  url and tls, as the form posts them
     *
     * @throws ValidationException
     * @throws InstallStepFailed When .env cannot be written. Nothing is written then.
     */
    public function __invoke(array $input): void
    {
        [$url, $mode] = $this->validated($input);

        $env = new EnvFile(self::KEYS);
        try {
            $env->write(['APP_URL' => $url, 'TEKSTACKS_TLS' => $mode->value]);
        } catch (RuntimeException $e) {
            throw new InstallStepFailed('The address could not be saved: '.$e->getMessage().' Let the web server write '.$env->path().', then try again.');
        }

        // This request's installer moves on to the next step; the next boot reads both from .env.
        config(['app.url' => $url, 'install.tls' => $mode->value]);

        Audit::record('install', 'address_confirmed', null, ['url' => $url, 'tls' => $mode->value]);

        $restart = config('install.web_restart');
        $this->restarting = is_string($restart) && $restart !== '' && @touch($restart);
    }

    /** Null when not on Docker. */
    public static function publishedPort(): ?int
    {
        $port = config('install.https_port');

        return is_numeric($port) ? (int) $port : null;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{string, TlsMode}
     *
     * @throws ValidationException
     */
    public function validated(array $input): array
    {
        $url = $input['url'] ?? null;
        if (is_string($url) && $url !== '' && ! str_contains($url, '://')) {
            $url = 'https://'.$url;
        }

        Validator::make(['url' => $url, 'tls' => $input['tls'] ?? null], [
            'url' => ['required', 'string', 'max:255', 'regex:'.self::HTTPS_ORIGIN],
            'tls' => ['required', 'string', Rule::enum(TlsMode::class)],
        ], [
            'url.required' => 'Enter the address people open TekStacks on.',
            'url.regex' => 'Enter https:// and a host name or IP address, with a port if you need one, and nothing after it.',
            'tls.*' => 'Choose how TekStacks gets its certificate.',
        ])->validate();

        preg_match(self::HTTPS_ORIGIN, $url, $parts);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? '';
        $mode = TlsMode::from($input['tls']);

        if (str_starts_with($host, '[') && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            throw ValidationException::withMessages(['url' => 'That is not an IPv6 address.']);
        }
        if ($port !== '' && ((int) $port < 1 || (int) $port > 65535)) {
            throw ValidationException::withMessages(['url' => 'The port must be between 1 and 65535.']);
        }
        // Behind a proxy the address is the proxy's: the port the container publishes HTTPS on is never its port.
        if ($mode === TlsMode::Proxy && $port !== '' && (int) $port === self::publishedPort()) {
            $port = '';
        }
        $published = $mode === TlsMode::Proxy ? null : self::publishedPort();
        if ($published !== null) {
            $port = $port === '' ? $published : (int) $port;
            if ($port !== $published) {
                throw ValidationException::withMessages(['url' => 'HTTPS is published on port '.$published.' (TEKSTACKS_HOST_HTTPS_PORT in the .env beside compose.yaml). Leave the port out, or change that setting and restart the stack.']);
            }
            $port = $port === 443 ? '' : (string) $port;
        }
        if (! $mode->allows($host)) {
            throw ValidationException::withMessages(['tls' => 'Let\'s Encrypt only issues certificates for a public name the internet can reach. For '.$host.', choose a private certificate authority or your own certificate.']);
        }

        return ['https://'.$host.($port === '' ? '' : ':'.(int) $port), $mode];
    }
}

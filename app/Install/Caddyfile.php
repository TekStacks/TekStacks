<?php

namespace App\Install;

use Illuminate\Validation\ValidationException;

class Caddyfile
{
    public const INSTALLER_PORT = 8080;

    public const HEALTH_PORT = 8081;

    public private(set) ?string $address = null;

    public private(set) ?string $warning = null;

    public function __construct(private readonly ConfirmAddress $confirm) {}

    public function render(?string $url, ?string $tls, string $dataRoot): string
    {
        $this->address = $this->warning = null;
        $site = $this->site($url, $tls, rtrim($dataRoot, '/'));
        $health = self::HEALTH_PORT;

        return <<<CADDY
            {
            	skip_install_trust
            	admin off
            	frankenphp
            	grace_period 10s
            }

            (tekstacks) {
            	root * /app/public
            	encode zstd br gzip

            	@reverb path /app /app/*
            	handle @reverb {
            		reverse_proxy reverb:8080
            	}

            	handle {
            		php_server
            	}
            }

            http://:{$health} {
            	bind 127.0.0.1
            	import tekstacks
            }

            {$site}

            CADDY;
    }

    private function site(?string $url, ?string $tls, string $dataRoot): string
    {
        $mode = TlsMode::tryFrom((string) $tls);
        if ($mode !== null) {
            try {
                // APP_URL is hand-editable: only a validated host and port may reach the config.
                [$address, $mode] = $this->confirm->validated(['url' => $url, 'tls' => $mode->value]);
                if ($mode !== TlsMode::Proxy && $this->port($address) !== $this->port((string) $url)) {
                    throw ValidationException::withMessages(['url' => 'HTTPS is published on port '.$this->port($address).' (TEKSTACKS_HOST_HTTPS_PORT in the .env beside compose.yaml), so APP_URL must carry that port.']);
                }
            } catch (ValidationException $e) {
                $this->warning = 'APP_URL is not an address TekStacks can be served on, so the installer stays on plain HTTP. '.$e->validator->errors()->first();
                $mode = null;
            }
        }

        if ($mode === TlsMode::Certificate) {
            $files = [$dataRoot.'/'.TlsMode::CERTIFICATE_FILE, $dataRoot.'/'.TlsMode::KEY_FILE];
            $missing = array_filter($files, fn (string $file) => ! is_file($file));
            if ($missing !== []) {
                $this->warning = 'Your own certificate is chosen but '.implode(' and ', $missing).' is missing, so the installer stays on plain HTTP. Add it, then restart the app container.';
                $mode = null;
            }
        }

        if ($mode === null) {
            return ':'.self::INSTALLER_PORT." {\n\timport tekstacks\n}";
        }

        $this->address = $address;
        if ($mode === TlsMode::Proxy) {
            // The proxy terminates HTTPS and forwards plain HTTP to the installer's published port, under any host name.
            return 'http://:'.self::INSTALLER_PORT." {\n\timport tekstacks\n}";
        }

        $tlsLine = match ($mode) {
            TlsMode::LetsEncrypt => '',
            TlsMode::Internal => "\ttls internal\n",
            TlsMode::Certificate => "\ttls {$files[0]} {$files[1]}\n",
        };

        return "{$address} {\n{$tlsLine}\timport tekstacks\n}";
    }

    private function port(string $url): int
    {
        return (int) (parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_PORT) ?? 443);
    }
}

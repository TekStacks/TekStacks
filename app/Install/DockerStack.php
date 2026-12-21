<?php

namespace App\Install;

final class DockerStack
{
    public const FOLDER = 'the TekStacks folder, where compose.yaml is';

    public static function running(): bool
    {
        $restart = config('install.web_restart');

        return is_string($restart) && $restart !== '';
    }

    /**
     * The plain HTTP address the installer answers on, from TEKSTACKS_HTTP_PORT: localhost on a bare port (8080 when
     * unset), or the address and port it is bound to.
     */
    public static function installerUrl(): string
    {
        $published = trim((string) config('install.http_port')) ?: '8080';
        $separator = strrpos($published, ':');
        $host = $separator === false ? '' : substr($published, 0, $separator);
        $port = $separator === false ? $published : substr($published, $separator + 1);

        if (in_array($host, ['', '0.0.0.0', '[::]'], true)) {
            $host = 'localhost';
        }

        return "http://{$host}:{$port}";
    }
}

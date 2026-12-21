<?php

namespace App\Support;

/**
 * The broadcaster settings a browser needs, read from config at run time. Nothing about the broadcaster is baked into
 * the committed public/build, so one build serves Pusher and Reverb, and switching is an .env change only. Anything
 * else (log, null) means no socket: the bell and lists keep themselves right by polling.
 */
class BroadcastConfig
{
    public static function live(): bool
    {
        return in_array(config('broadcasting.default'), ['pusher', 'reverb'], true);
    }

    /**
     * Pusher's public key and cluster, or Reverb's public key and the page's own host and port.
     * Null where live updates are off or the key is missing. Never a secret.
     *
     * @return array<string, string|int>|null
     */
    public static function browser(): ?array
    {
        $settings = match (config('broadcasting.default')) {
            'pusher' => [
                'broadcaster' => 'pusher',
                'key' => (string) config('broadcasting.connections.pusher.key'),
                'cluster' => (string) config('broadcasting.connections.pusher.options.cluster'),
            ],
            'reverb' => [
                'broadcaster' => 'reverb',
                'key' => (string) config('broadcasting.connections.reverb.key'),
                'host' => request()->getHost(),
                'port' => (int) request()->getPort(),
            ],
            default => null,
        };

        return $settings !== null && filled($settings['key']) ? $settings : null;
    }
}

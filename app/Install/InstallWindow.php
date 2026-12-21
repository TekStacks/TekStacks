<?php

namespace App\Install;

/**
 * Whether this request is served by the app, the install gate or the page saying to run tekstacks:install,
 * read once at boot: the install routes are mounted, and sessions and cache moved to files, by what it says.
 *
 * A configured database with no token is the app, whatever the seal says: a running install from before the seal
 * existed, and the test suite, read that way. The database
 * is asked only when a token is on disk, so a live install with none never queries for the seal on a request.
 */
class InstallWindow
{
    private ?InstallPhase $phase = null;

    public function __construct(private readonly InstallState $state, private readonly InstallToken $token) {}

    public function phase(): InstallPhase
    {
        return $this->phase ??= match (true) {
            $this->token->exists() => $this->state->sealed() ? InstallPhase::Live : InstallPhase::Gate,
            $this->state->configured(), $this->state->sealed() => InstallPhase::Live,
            default => InstallPhase::Welcome,
        };
    }

    /** Whether the installer, rather than the app, answers this request. */
    public function open(): bool
    {
        return $this->phase() !== InstallPhase::Live;
    }
}

<?php

namespace App\Auth\Oidc;

use App\Audit\Audit;
use App\Models\OidcSettings;
use App\Tenancy\Tenancy;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Cache;

/**
 * Collects what one OIDC sign in learned, and while debug is on, keeps it for the Sign in page and turns debug off.
 *
 * Only claims from a token that passed every check are kept; tokens, the authorization code and the client secret
 * never reach this class.
 */
#[Scoped]
final class OidcDebug
{
    public const TTL_SECONDS = 300;

    /** Claims that only serve the token checks. */
    private const DROPPED = ['nonce', 'at_hash', 'c_hash'];

    /** @var array<string, mixed>|null */
    private ?array $claims = null;

    private ?string $verdict = null;

    /** Starts a new attempt, forgetting anything an earlier one in this process collected. */
    public function begin(): void
    {
        $this->claims = null;
        $this->verdict = null;
    }

    /** @param  array<string, mixed>  $claims  the ID token's claims, after every check passed */
    public function checked(array $claims): void
    {
        $this->claims = array_diff_key($claims, array_flip(self::DROPPED));
    }

    public function verdict(string $verdict): void
    {
        $this->verdict = $verdict;
    }

    /**
     * Keeps the attempt when debug is on, and turns debug off, so only one attempt is kept.
     *
     * @param  string  $outcome  what the person was shown
     * @param  string|null  $reason  the refusal's reason, when refused
     */
    public function record(string $outcome, ?string $reason = null): void
    {
        $attempt = ['at' => now()->getTimestamp(), 'outcome' => $outcome, 'reason' => $reason, 'verdict' => $this->verdict, 'claims' => $this->claims];
        $this->begin();

        $settings = OidcProvider::onThisInstall() ? OidcSettings::current() : null;
        if (! $settings?->debug || OidcSettings::whereKey($settings->getKey())->where('debug', true)->update(['debug' => false]) !== 1) {
            return;
        }

        Cache::put(self::key(), $attempt, self::TTL_SECONDS);
        Audit::record('oidc_settings', 'debug_recorded');
    }

    /** @return array{at: int, outcome: string, reason: string|null, verdict: string|null, claims: array<string, mixed>|null}|null */
    public function latest(): ?array
    {
        return Cache::get(self::key());
    }

    public function forget(): void
    {
        Cache::forget(self::key());
    }

    private static function key(): string
    {
        return 'oidc.debug.'.app(Tenancy::class)->tenant()->getKey();
    }
}

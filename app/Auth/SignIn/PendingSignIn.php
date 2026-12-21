<?php

namespace App\Auth\SignIn;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * A sign in that passed its first factor and still owes the second step, kept
 * in the session for fifteen minutes. It names its guard, so an admin
 * sign in is never finished on the user side or the reverse.
 */
final readonly class PendingSignIn
{
    public const SESSION_KEY = 'signin.pending';

    public const TTL_SECONDS = 900;

    public function __construct(
        public string $id,
        public string $guard,
        public int|string $accountId,
        public SignInMethod $method,
        public string $origin,
        public SecondStep $step,
        public int $createdAt,
        public ?string $intendedUrl,
        public ?string $codeId = null,
        public int $resends = 0,
    ) {}

    public static function begin(string $guard, int|string $accountId, SignInMethod $method, string $origin, SecondStep $step, ?string $intendedUrl): self
    {
        return new self(Str::random(40), $guard, $accountId, $method, $origin, $step, now()->getTimestamp(), $intendedUrl);
    }

    public static function fromSession(Session $session): ?self
    {
        $data = $session->get(self::SESSION_KEY);

        if (! is_array($data) || ! isset($data['id'], $data['guard'], $data['account_id'], $data['method'], $data['step'], $data['created_at'])) {
            return null;
        }

        $method = SignInMethod::tryFrom((string) $data['method']);
        $step = SecondStep::tryFrom((string) $data['step']);

        if ($method === null || $step === null) {
            return null;
        }

        return new self((string) $data['id'], (string) $data['guard'], $data['account_id'], $method, (string) ($data['origin'] ?? 'login'), $step,
            (int) $data['created_at'], $data['intended_url'] ?? null, $data['code_id'] ?? null, (int) ($data['resends'] ?? 0));
    }

    public function store(Session $session): void
    {
        $session->put(self::SESSION_KEY, [
            'id' => $this->id, 'guard' => $this->guard, 'account_id' => $this->accountId, 'method' => $this->method->value,
            'origin' => $this->origin, 'step' => $this->step->value, 'created_at' => $this->createdAt,
            'intended_url' => $this->intendedUrl, 'code_id' => $this->codeId, 'resends' => $this->resends,
        ]);
    }

    public function withStep(SecondStep $step): self
    {
        return new self($this->id, $this->guard, $this->accountId, $this->method, $this->origin, $step, $this->createdAt, $this->intendedUrl);
    }

    public function withCode(string $codeId, int $resends): self
    {
        return new self($this->id, $this->guard, $this->accountId, $this->method, $this->origin, $this->step, $this->createdAt, $this->intendedUrl, $codeId, $resends);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    public function isExpired(): bool
    {
        return now()->getTimestamp() - $this->createdAt >= self::TTL_SECONDS;
    }
}

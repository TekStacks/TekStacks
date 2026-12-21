<?php

namespace App\Auth\SignIn;

use ValueError;

/**
 * The first factor that started a sign in: one of the core's own, or a registered sign in provider, whose key is the
 * method's value (such as `oidc`). The value is what the activity log, sessions and login tickets store.
 *
 * One instance per value, so methods compare with ===.
 *
 * @api
 */
final class SignInMethod
{
    private const CORE = [
        'password' => 'Password',
        'passkey' => 'Passkey',
        'signup' => 'New account',
        'recovery' => 'Break glass recovery',
        'demo' => 'Public demo',
    ];

    /** @var array<string, self> */
    private static array $made = [];

    private function __construct(public readonly string $value) {}

    public static function password(): self
    {
        return self::make('password');
    }

    public static function passkey(): self
    {
        return self::make('passkey');
    }

    public static function signup(): self
    {
        return self::make('signup');
    }

    public static function recovery(): self
    {
        return self::make('recovery');
    }

    public static function demo(): self
    {
        return self::make('demo');
    }

    /** Signing in with the registered provider under this key. */
    public static function provider(string $key): self
    {
        return self::tryFrom($key) !== null && ! self::isCore($key) ? self::make($key) : throw new ValueError("No sign in provider '{$key}' is registered.");
    }

    /** Whether the value names one of the core's own methods, which no provider may take. */
    public static function isCore(string $value): bool
    {
        return isset(self::CORE[$value]);
    }

    /** The method stored under this value; a provider's only while it is registered. */
    public static function tryFrom(string $value): ?self
    {
        return self::isCore($value) || app(SignInProviders::class)->find($value) !== null ? self::make($value) : null;
    }

    public static function from(string $value): self
    {
        return self::tryFrom($value) ?? throw new ValueError("'{$value}' is not a sign in method.");
    }

    /** The provider this method signs in with, or null for the core's own methods. */
    public function signInProvider(): ?SignInProvider
    {
        return self::isCore($this->value) ? null : app(SignInProviders::class)->find($this->value);
    }

    public function label(): string
    {
        return self::CORE[$this->value] ?? $this->signInProvider()?->label() ?? $this->value;
    }

    private static function make(string $value): self
    {
        return self::$made[$value] ??= new self($value);
    }
}

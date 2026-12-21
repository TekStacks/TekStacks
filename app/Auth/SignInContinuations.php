<?php

namespace App\Auth;

/**
 * What a central sign in can be for besides signing in, from packages. A package adds its continuation from its
 * service provider's boot():
 *
 *     $this->app->make(SignInContinuations::class)->add(new ConnectAnAssistant);
 *
 * @api
 */
final class SignInContinuations
{
    /** @var array<string, SignInContinuation> */
    private array $continuations = [];

    public function add(SignInContinuation $continuation): static
    {
        $this->continuations[$continuation->parameter()] = $continuation;

        return $this;
    }

    public function get(string $parameter): ?SignInContinuation
    {
        return $this->continuations[$parameter] ?? null;
    }

    /** @return list<SignInContinuation> */
    public function all(): array
    {
        return array_values($this->continuations);
    }
}

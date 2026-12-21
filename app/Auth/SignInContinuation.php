<?php

namespace App\Auth;

/**
 * Something a person signs in to finish, started outside their company's host: the central sign in on app. reads the
 * continuation's query parameter, says what signing in will do, and sends the person on to the continuation's page on
 * their company's host. Registered with SignInContinuations.
 *
 * @api
 */
interface SignInContinuation
{
    /** The central sign in's query parameter carrying the value, such as `assistant`. */
    public function parameter(): string;

    /** What signing in will do, completing "Sign in to ...", or null when the value names nothing still waiting. */
    public function purpose(string $value): ?string;

    /** The path on the company's host that signing in leads to. */
    public function path(string $value): string;
}

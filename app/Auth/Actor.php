<?php

namespace App\Auth;

/**
 * Whoever a write class acts for: a signed in user or an API token. Null
 * in place of an actor means the system itself (a sync, a job, the demo seeder), which needs no permission.
 */
interface Actor
{
    /**
     * @param  iterable<string>|string  $abilities
     * @param  array<mixed>|mixed  $arguments
     */
    public function can($abilities, $arguments = []);
}

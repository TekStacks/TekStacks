<?php

use Laravel\Fortify\Features;

return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    // Usernames are lowercased before saving, as some database string fields are case sensitive.
    'lowercase_usernames' => true,

    // Where people go after signing in or resetting a password.
    'home' => '/',

    'prefix' => '',

    'domain' => null,

    'middleware' => ['web'],

    // Logins are throttled per email and IP address combination.
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        'passkeys' => 'passkeys',
    ],

    'views' => true,

    'passkeys' => [
        'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),
        'allowed_origins' => [config('app.url')],
        'timeout' => 60000,
    ],

    // Sign up is not Fortify's: it creates a tenant, organization and owner together (the billing package's sign up).
    // Fortify's routes are not registered either; routes/web.php mounts its controllers on tenant hosts.
    'features' => [
        Features::resetPasswords(),
        Features::emailVerification(),
    ],

];

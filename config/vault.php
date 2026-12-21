<?php

/*
 * VAULT_KEY wraps each company's data key. It is its own key, never APP_KEY, and is kept out of the database backups:
 * a dump alone cannot decrypt a secret.
 */
return [
    'key' => env('VAULT_KEY'),

    // Showing secrets: past this many in an hour the company's Admins are emailed; at the hard cap showing stops.
    'notify_after' => 25,
    'hourly_cap' => 60,

    // Old values kept per secret, so a mistaken change can be undone.
    'versions' => 10,
];

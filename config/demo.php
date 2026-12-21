<?php

return [

    // Never set on the customer instance.
    // DEMO_MODE turns this instance into the public demo: anyone can sign in to the demo companies, nothing reaches the
    // outside world, and everything is put back every few hours.
    'enabled' => (bool) env('DEMO_MODE', false),

    // The demo companies are seeded again on these hours (UTC), on the hour.
    'reset_every_hours' => 3,

    // On the customer instance: where "Try the demo" goes (the demo instance's apex). Unset hides the button.
    'url' => env('DEMO_URL'),

    // On the demo instance: the real site, for "Start your own".
    'site_url' => env('DEMO_SITE_URL', 'https://tekstacks.com'),

    // On the demo instance: sign up on the real site's app host.
    'signup_url' => env('DEMO_SIGNUP_URL', 'https://app.tekstacks.com/register'),

];

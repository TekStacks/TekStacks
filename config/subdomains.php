<?php

return [

    // What a company's subdomain may be, at sign up and when a platform admin renames one. Beyond the floor below, a
    // refused name is on the list staff keep on the admin site under Banned names. The floor stays here, out of its
    // reach.
    'min' => 3,

    'max' => 40,

    // Always refused, as reserved names: the hosts the app serves and the demo companies demo:reset deletes.
    'platform' => ['app', 'admin', 'auth', 'www', 'api', 'mail', 'help', 'docs', 'status', 'summit', 'fscu'],

];

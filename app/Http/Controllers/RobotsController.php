<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/** robots.txt for every host: company, sign in and admin hosts ask not to be crawled. A public site may answer its own. */
class RobotsController
{
    public function __invoke(): Response
    {
        return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

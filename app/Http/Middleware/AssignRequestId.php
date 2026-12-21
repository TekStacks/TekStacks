<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an id that its audit entries, logs and queued jobs
 * share, so everything one request caused can be found together. The id is
 * also kept on the request itself, which queued jobs do not carry, so the
 * audit log can tell a request from a job it queued.
 */
class AssignRequestId
{
    /** The request attribute holding this request's id. */
    public const ATTRIBUTE = 'request_id';

    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid();
        Context::add('request_id', $id);
        $request->attributes->set(self::ATTRIBUTE, $id);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protections on every response: no framing by other sites, which stops clickjacking a confirm button (the
 * found equipment preview frames the company's own page, so the same site may); https only once seen over https; no
 * type guessing; and only the origin, never the full address, sent to other sites. There is no content security
 * policy beyond frame-ancestors.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $policy = $headers->get('Content-Security-Policy');
        if ($policy === null) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'self'");
        } elseif (! str_contains($policy, 'frame-ancestors')) {
            $headers->set('Content-Security-Policy', rtrim($policy, '; ')."; frame-ancestors 'self'");
        }
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}

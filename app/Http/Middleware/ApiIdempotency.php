<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates accept an Idempotency-Key header: a repeat with the same key from the
 * same token or person within 24 hours gets the first answer back instead of making a second record. Only a success is kept,
 * so a refused create can be fixed and sent again with the same key. Two at once with one key: the second waits for
 * the first, then gets its answer. A route may keep its answer for fewer minutes (`api.idempotent:60`), as the upload
 * request create does, whose answer holds a link that lasts an hour.
 */
class ApiIdempotency
{
    public const HOURS = 24;

    public function handle(Request $request, Closure $next, ?string $minutes = null): Response
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return $next($request);
        }
        if (strlen($key) > 255) {
            return AuthenticateApiToken::validation('Idempotency-Key', 'The Idempotency-Key header may not be longer than 255 characters.');
        }

        // The actor's class as well as its id: a token and a person may share an integer id.
        $actor = AuthenticateApiToken::token($request);
        $cacheKey = 'api-idempotency:'.$actor->getMorphClass().':'.$actor->getKey().':'.hash('sha256', $request->path().'|'.$key);

        $keep = $minutes === null ? now()->addHours(self::HOURS) : now()->addMinutes((int) $minutes);

        return Cache::lock($cacheKey.':lock', 30)->block(10, function () use ($cacheKey, $keep, $request, $next) {
            if (($kept = Cache::get($cacheKey)) !== null) {
                return new JsonResponse($kept['body'], $kept['status'], ['Idempotent-Replayed' => 'true'], json: true);
            }

            $response = $next($request);
            if ($response->isSuccessful()) {
                Cache::put($cacheKey, ['status' => $response->getStatusCode(), 'body' => $response->getContent()], $keep);
            }

            return $response;
        });
    }
}

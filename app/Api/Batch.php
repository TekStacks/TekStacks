<?php

namespace App\Api;

use App\Http\Middleware\AuthenticateApiToken;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Many writes in one call: each operation is a request to an existing v1 write route,
 * run inside this process through the same middleware, permission and plan checks, controller, validation and write
 * class as when sent alone, as the same token or person. All run in one transaction, in the order given: every
 * operation is tried, so every failure is reported at once, and any failure rolls all of them back.
 */
final class Batch
{
    public const MAX = 200;

    public function __construct(private readonly Router $router) {}

    /**
     * The v1 route an operation names, when it is one a batch may run: a POST or PATCH taking a JSON body, never the
     * batch itself.
     */
    public function route(string $method, string $path): ?Route
    {
        if (! in_array($method, ['POST', 'PATCH'], true) || preg_match('#^/[A-Za-z0-9_./-]*$#', $path) !== 1 || str_contains($path, '..')) {
            return null;
        }
        try {
            $route = $this->router->getRoutes()->match(Request::create(ApiHost::url('/v1'.$path), $method));
        } catch (HttpExceptionInterface) {
            return null;
        }

        $v1 = ltrim(ApiHost::basePath().'/v1/', '/');

        return str_starts_with($route->uri(), $v1) && $route->uri() !== $v1.'batch' && ($route->getAction(AuthenticateApiToken::BODY) ?? 'json') === 'json'
            ? $route : null;
    }

    /**
     * @param  list<array{method: string, path: string, body?: array<string, mixed>}>  $operations  checked with route()
     * @return array{0: bool, 1: list<array{status: int, body: mixed}>} whether all succeeded (and were kept), and each answer
     */
    public function run(ApiToken|User $actor, array $operations): array
    {
        $outer = app('request');
        $answers = [];
        DB::beginTransaction();
        try {
            foreach ($operations as $i => $operation) {
                $resolved = $this->references($operation, $answers, $i);
                $answers[] = is_string($resolved) ? ['status' => 422, 'body' => ['message' => $resolved]] : $this->dispatch($actor, $outer, $resolved);
            }
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            self::bind($outer);
        }

        $ok = collect($answers)->every(fn (array $a) => $a['status'] >= 200 && $a['status'] < 300);
        $ok ? DB::commit() : DB::rollBack();

        return [$ok, $answers];
    }

    /**
     * An operation with each "$ref:N" (in its path, or as a whole value in its body) replaced by the id of the record
     * operation N added or changed, so a batch can add a location and then rooms at it. Only earlier operations can be
     * named. A reference that cannot be filled is the reason, in words.
     *
     * @param  array{method: string, path: string, body?: array<string, mixed>}  $operation
     * @param  list<array{status: int, body: mixed}>  $answers  the earlier operations' answers
     * @return array{method: string, path: string, body?: array<string, mixed>}|string
     */
    private function references(array $operation, array $answers, int $index): array|string
    {
        $problem = null;
        $fill = function (string $value) use ($answers, $index, &$problem): string {
            return (string) preg_replace_callback('/\$ref:(\d+)/', function (array $m) use ($answers, $index, &$problem) {
                $n = (int) $m[1];
                $id = $answers[$n]['body']['data']['id'] ?? null;
                if ($n >= $index || ! is_string($id) || $answers[$n]['status'] >= 300) {
                    $problem ??= "\$ref:{$n} names no record: it has to be an earlier operation that succeeded.";

                    return $m[0];
                }

                return $id;
            }, $value);
        };
        $walk = function (mixed $value) use (&$walk, $fill) {
            return match (true) {
                is_array($value) => array_map($walk, $value),
                is_string($value) && preg_match('/^\$ref:\d+$/', $value) === 1 => $fill($value),
                default => $value,
            };
        };
        $operation['path'] = $fill($operation['path']);
        $operation['body'] = $walk($operation['body'] ?? []);

        return $problem ?? $operation;
    }

    /**
     * @param  array{method: string, path: string, body?: array<string, mixed>}  $operation
     * @return array{status: int, body: mixed}
     */
    private function dispatch(ApiToken|User $actor, Request $outer, array $operation): array
    {
        $inner = Request::create(ApiHost::url('/v1'.$operation['path']), $operation['method'], [], [], [], [
            'REMOTE_ADDR' => $outer->server('REMOTE_ADDR'),
            'HTTP_USER_AGENT' => $outer->server('HTTP_USER_AGENT'),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], json_encode((object) ($operation['body'] ?? []), JSON_THROW_ON_ERROR));
        $inner->attributes->set($actor instanceof User ? AuthenticateApiToken::PERSON : AuthenticateApiToken::BATCHED, $actor);

        self::bind($inner);
        $response = $this->router->dispatch($inner);
        $content = $response->getContent();

        return ['status' => $response->getStatusCode(), 'body' => is_string($content) && $content !== '' ? json_decode($content, true) : null];
    }

    /** The request the container hands controllers and helpers, as the HTTP kernel binds it. */
    private static function bind(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }
}

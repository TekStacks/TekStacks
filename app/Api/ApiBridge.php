<?php

namespace App\Api;

use App\Http\Middleware\AuthenticateApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Response;

/**
 * How code acting for a person calls the API's own code, such as an assistant's tool in a package: the same /v1 route,
 * its permission and plan checks (api.allows), its controller, validation, write class and resource, with the person as
 * the actor in place of a token. The request is made inside this process and never leaves it; the person rides on it as
 * a request attribute, which nothing outside can set.
 */
final class ApiBridge
{
    public function __construct(private readonly Router $router) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body  a JSON object for a write, null for none
     * @return array{status: int, json: array<string, mixed>|null, type: string}
     */
    public function call(User $person, string $method, string $path, array $query = [], ?array $body = null): array
    {
        $outer = app('request');
        $url = ApiHost::url('/v1'.$path).($query !== [] ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $inner = Request::create($url, $method, [], [], [], [
            'REMOTE_ADDR' => $outer->server('REMOTE_ADDR'),
            'HTTP_USER_AGENT' => $outer->server('HTTP_USER_AGENT'),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $body === null ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        $inner->attributes->set(AuthenticateApiToken::PERSON, $person);

        self::bind($inner);
        try {
            $response = $this->router->dispatch($inner);
        } finally {
            // The outer request goes on as itself.
            self::bind($outer);
        }

        return self::read($response);
    }

    /** The request the container hands controllers and helpers, as the HTTP kernel binds it. */
    private static function bind(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }

    /** @return array{status: int, json: array<string, mixed>|null, type: string} */
    private static function read(Response $response): array
    {
        $type = (string) $response->headers->get('Content-Type');
        $content = str_contains($type, 'json') ? $response->getContent() : false;
        $json = is_string($content) && $content !== '' ? json_decode($content, true) : null;

        return ['status' => $response->getStatusCode(), 'json' => is_array($json) ? $json : null, 'type' => $type];
    }
}

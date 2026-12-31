<?php

namespace App\Http\Middleware;

use App\Accounts\AccountStatus;
use App\Audit\Audit;
use App\Auth\Permissions;
use App\Http\Resources\RequestActor;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Closure;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Facades\CauserResolver;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request on the API host: who (the bearer token), which
 * company (the token's), which client (the token's one, or ?client= for an all clients token), the rate limit, and
 * the audit context every write runs in. Stateless: no session, no cookie, no CSRF.
 */
class AuthenticateApiToken
{
    public const PER_MINUTE = 120;

    /** The route action key naming how a write's body is read: json (the default), multipart, either or raw. */
    public const BODY = 'api_body';

    /**
     * The request attribute naming the person an assistant acts for. Only App\Api\ApiBridge sets it, on a request it
     * makes inside this process for code that already checked the person: an attribute never comes from outside.
     */
    public const PERSON = 'api.person';

    /**
     * The request attribute naming the token an operation of a batch runs as. Only App\Api\Batch sets it, on a request
     * it makes inside a POST /v1/batch this middleware already let through, so the token is not looked up or counted
     * against the rate limit again: a batch counts once.
     */
    public const BATCHED = 'api.batched_token';

    public function __construct(private readonly Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (($person = $request->attributes->get(self::PERSON)) instanceof User) {
            return $this->asPerson($person, $request, $next);
        }

        $batched = $request->attributes->get(self::BATCHED);
        $token = $batched instanceof ApiToken ? $batched : ApiToken::findByToken((string) $request->bearerToken());

        if ($token === null || ! $token->isUsable()) {
            return self::error(401, 'The API token is missing, unknown, expired or revoked.', ['WWW-Authenticate' => 'Bearer']);
        }

        $tenant = Tenant::find($token->tenant_id);
        if ($tenant === null) {
            return self::error(401, 'The API token is missing, unknown, expired or revoked.', ['WWW-Authenticate' => 'Bearer']);
        }

        $limiter = 'api-token:'.$token->getKey();
        if (! $batched instanceof ApiToken && RateLimiter::tooManyAttempts($limiter, self::PER_MINUTE)) {
            $retry = RateLimiter::availableIn($limiter);

            return self::error(429, 'Too many requests. Try again in '.$retry.' seconds.', [
                'Retry-After' => $retry, 'X-RateLimit-Limit' => self::PER_MINUTE, 'X-RateLimit-Remaining' => 0, 'X-RateLimit-Reset' => now()->addSeconds($retry)->getTimestamp(),
            ]);
        }
        if (! $batched instanceof ApiToken) {
            RateLimiter::hit($limiter, 60);
            $this->touch($token, $request);
        }

        if (app(AccountStatus::class)->state($tenant)->locked()) {
            return self::error(403, 'This company\'s plan is not active.');
        }

        $this->tenancy->initialize($tenant);
        $this->tenancy->withoutCompanysOwn();
        FilamentTimezone::set($tenant->timezone ?: 'UTC');

        if (in_array($request->method(), ['POST', 'PUT', 'PATCH'], true) && ($refused = self::readBody($request)) !== null) {
            return $refused;
        }

        if (($refused = $this->chooseClient($token, $tenant, $request)) !== null) {
            return $refused;
        }

        $request->attributes->set(RequestActor::ATTRIBUTE, $token);

        CauserResolver::setCauser($token);
        try {
            $response = Audit::as('api', fn () => $next($request));
        } finally {
            CauserResolver::setCauser(null);
        }

        $response->headers->set('X-RateLimit-Limit', (string) self::PER_MINUTE);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($limiter, self::PER_MINUTE));

        return $response;
    }

    /**
     * A tool call of the person's assistant: their company is already set and checked, the audit
     * context names them and the assistant, and the rate limit is per tool call. The body and the client are read as
     * for a token for all clients; the person is the actor every endpoint and write class asks.
     */
    private function asPerson(User $person, Request $request, Closure $next): Response
    {
        $tenant = $this->tenancy->tenant();
        if ((int) $tenant->getKey() !== (int) $person->tenant_id) {
            return self::error(401, 'Not signed in to this company.');
        }
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH'], true) && ($refused = self::readBody($request)) !== null) {
            return $refused;
        }
        if (($refused = $this->chooseClient(null, $tenant, $request)) !== null) {
            return $refused;
        }
        $request->attributes->set(RequestActor::ATTRIBUTE, $person);

        return $next($request);
    }

    /** Who is on this request: the token, or the person behind an assistant. */
    public static function token(Request $request): ApiToken|User
    {
        return $request->attributes->get(RequestActor::ATTRIBUTE);
    }

    /**
     * Refused for a missing permission, in the actor's terms: "This token does not have assets.update." for a token,
     * "You don't have permission to edit equipment." for a person.
     */
    public static function lacks(Request $request, string ...$anyOf): JsonResponse
    {
        if (self::token($request) instanceof User) {
            $labels = collect(Permissions::details())->collapse();
            $words = collect($anyOf)->map(fn (string $p) => lcfirst((string) preg_replace('/\s*\(.*\)$/', '', $labels[$p]['label'] ?? $p)))->join(' or ');

            return self::error(403, "You don't have permission to {$words}.");
        }

        return self::error(403, 'This token does not have '.implode(' or ', $anyOf).'.');
    }

    /** When and from where it was last used, written at most once a minute and never audited. */
    private function touch(ApiToken $token, Request $request): void
    {
        if ($token->last_used_at !== null && $token->last_used_at->gt(now()->subMinute()) && $token->last_used_ip === $request->ip()) {
            return;
        }

        ApiToken::withoutGlobalScope(TenantScope::class)->whereKey($token->getKey())
            ->update(['last_used_at' => now(), 'last_used_ip' => $request->ip()]);
    }

    /**
     * A token for one client works only there. A token for all clients may name one with ?client= (or `client` in a
     * write body); without it, lists cover every client. Working in one client, a token reads that client's records
     * alone. A company that does not manage clients works in its own.
     */
    private function chooseClient(?ApiToken $token, Tenant $tenant, Request $request): ?JsonResponse
    {
        $named = $request->query('client', $request->request->get('client'));

        if ($token?->organization_id !== null) {
            $organization = Organization::find($token->organization_id);
            if ($organization === null) {
                return self::error(401, 'The API token is missing, unknown, expired or revoked.');
            }
            if ($named !== null && $named !== $organization->public_id) {
                return self::error(403, 'This token works only in '.$organization->name.'.');
            }
            $this->tenancy->useOrganization($organization);

            return null;
        }

        if (! $tenant->managesClients()) {
            if ($named !== null) {
                return self::validation('client', 'This company does not manage clients.');
            }
            $this->tenancy->useOrganization($tenant->defaultOrganization());

            return null;
        }

        if ($named === null) {
            $this->tenancy->useAllOrganizations();

            return null;
        }

        $organization = is_string($named) ? Organization::where('public_id', $named)->first() : null;
        if ($organization === null) {
            return self::validation('client', 'The selected client is invalid.');
        }
        $this->tenancy->useOrganization($organization);

        return null;
    }

    /**
     * A write's body is a JSON object, or nothing at all. It is read as JSON whatever the Content-Type says, and
     * nothing else (a form post, a query string) is read as the body. Two kinds of route say otherwise with an
     * `api_body` key in their action: `multipart` (an attachment upload) reads the form's fields and file, `either` (a
     * location's image, an upload or an address) reads a multipart form when one is sent and JSON otherwise, and `raw` (a
     * piece of a chunked upload) has bytes for a body and no fields at all.
     */
    private static function readBody(Request $request): ?JsonResponse
    {
        $kind = $request->route()?->getAction(self::BODY) ?? 'json';
        if ($kind === 'raw') {
            $request->request = new InputBag;

            return null;
        }
        $multipart = str_starts_with(strtolower((string) $request->header('Content-Type')), 'multipart/form-data');
        if ($kind === 'either' && $multipart) {
            return null;
        }
        if ($kind === 'multipart') {
            if (! str_starts_with(strtolower((string) $request->header('Content-Type')), 'multipart/form-data') && $request->allFiles() === []) {
                return self::error(400, 'Send the file as multipart/form-data.');
            }

            return null;
        }

        $content = trim((string) $request->getContent());
        $decoded = $content === '' ? [] : json_decode($content, true);

        // An empty array is an empty body; any other list is not an object.
        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            return self::error(400, 'The request body is not a JSON object.');
        }

        $body = new InputBag($decoded);
        $request->setJson($body);
        $request->request = $body;

        return null;
    }

    /** @param  array<string, mixed>  $headers */
    public static function error(int $status, string $message, array $headers = []): JsonResponse
    {
        return response()->json(['message' => $message], $status, $headers);
    }

    public static function validation(string $field, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }
}

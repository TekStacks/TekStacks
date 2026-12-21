<?php

namespace App\Http\Middleware;

use App\Api\ApiHost;
use App\Demo\Demo;
use App\Http\Controllers\DemoController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the public demo instance only (config/demo.php): anything that reaches real people or real services is refused
 * with a "Not in the demo" page, the public site is not served, and nothing answers while demo:reset
 * seeds the companies again. Its .env holds no payment, mail, Cloudflare or sign in provider credentials either; this is
 * what makes those refusals read as intended rather than as errors.
 */
class DemoGuard
{
    /** Routes that send mail, take money, call a sign in provider or Cloudflare, store uploads, or change how someone signs in. */
    private const REFUSED = [
        'password.*', 'account.secure', 'invitation.accept', 'login.oidc', 'login.oidc.callback', 'security.oidc',
        'security', 'billing', 'storage.settings', 'settings.data-export', 'settings.data-export.*',
        'files.uploads.*', 'livewire.upload-file', 'webhooks.ses', 'verification.send',
    ];

    /** The parameter a package's route names this middleware with, `DemoGuard:refuse`, to be refused on the demo. */
    public const REFUSE = 'refuse';

    public function handle(Request $request, Closure $next, ?string $refuse = null): Response
    {
        if (! Demo::active()) {
            return $next($request);
        }

        // The API host serves the API and its reference on the demo, nothing else, and uploads no file, as the app
        // uploads none.
        if (ApiHost::is($request)) {
            $allowed = $request->routeIs('api.reference')
                || ($request->is('v1/*') && ! $request->is('v1/uploads', 'v1/uploads/*', 'v1/docs/*/attachments'));

            return $allowed ? $next($request) : response()->json(['message' => 'Not in the demo.'], 403);
        }

        if (Demo::isResetting() && ! $request->routeIs('session.token')) {
            return response()->view('demo.resetting', [], 503)->header('Retry-After', '60');
        }

        $host = $request->getHost();

        // No platform admin on the demo, for anyone.
        abort_if($host === config('tenancy.admin_domain'), 404);

        // The apex (tekstacks.net) is the demo's landing page, listing each company and its login, and nothing else: none
        // of the public site is served here. The app host has nothing of its own either.
        if ($host === config('tenancy.base_domain')) {
            return match (true) {
                $request->path() === 'robots.txt' => $next($request),
                $request->path() === '/' => app(DemoController::class)->choose(),
                default => redirect()->away('https://'.config('tenancy.base_domain').'/'),
            };
        }
        if ($host === config('tenancy.app_domain')) {
            return $request->routeIs('register')
                ? redirect()->away((string) config('demo.signup_url'))
                : redirect()->away('https://'.config('tenancy.base_domain').'/');
        }

        if ($refuse === self::REFUSE || $request->routeIs(...self::REFUSED)) {
            return $request->isMethod('GET') && ! $request->expectsJson()
                ? response()->view('demo.blocked', [], 403)
                : response()->json(['message' => 'Not in the demo.'], 403);
        }

        return $next($request);
    }
}

<?php

use App\Api\ApiHost;
use App\Auth\SignInRedirects;
use App\Http\Controllers\PhoneHandOffController;
use App\Http\Middleware\ApiAllows;
use App\Http\Middleware\ApiIdempotency;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\CheckSessionGeneration;
use App\Http\Middleware\DemoGuard;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\InstallGate;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\WithoutCookies;
use App\Http\Responses\PageExpiredResponse;
use App\Install\InstallPhase;
use App\Install\InstallWindow;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // The public API on its own host, so no /api prefix, and stateless: none of the web group.
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The browser installer, only while the install is unsealed with a token on disk.
        then: function (): void {
            if (app(InstallWindow::class)->phase() === InstallPhase::Gate) {
                require base_path('routes/install.php');
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Forwarded IPs and X-Forwarded-Proto only, believed from Cloudflare and, outside production, from private
        // networks, never from everyone.
        $middleware->replace(TrustProxies::class, App\Http\Middleware\TrustProxies::class);

        $middleware->prepend(AssignRequestId::class);
        // While the install is unsealed the installer answers every request, ahead of sessions and tenants.
        $middleware->prepend(InstallGate::class);
        // Ahead of the installer, so the links and redirects it builds carry the proxy's scheme.
        $middleware->prepend(App\Http\Middleware\TrustProxies::class);
        $middleware->append(SecurityHeaders::class);

        // Map tiles through TekStacks leave without cookies, so Cloudflare can cache them.
        $middleware->prependToGroup('web', WithoutCookies::class);

        $middleware->appendToGroup('web', DemoGuard::class);

        // The tenant must be known before anyone is authenticated, because the
        // user lookup runs through the tenant scope.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ResolveTenant::class,
        );

        // A phone hand off's claim is a random secret checked against its hash; encrypting it adds nothing.
        $middleware->encryptCookies(except: [PhoneHandOffController::COOKIE]);

        // SNS posts SES events and received help desk mail with no session; the URL secret and AWS's
        // signature stand in for the token.
        $middleware->validateCsrfTokens(except: ['webhooks/ses/*']);

        $middleware->redirectGuestsTo(fn (Request $request) => app(SignInRedirects::class)->guest($request));
        $middleware->redirectUsersTo(fn (Request $request) => app(SignInRedirects::class)->user($request));

        // Nothing else: records are looked up inside the token's company, never bound before the token is checked.
        $middleware->group('api', [DemoGuard::class]);

        $middleware->alias([
            'api.allows' => ApiAllows::class,
            'api.idempotent' => ApiIdempotency::class,
            'session.generation' => CheckSessionGeneration::class,
            'tenant' => ResolveTenant::class,
            'feature' => EnsureFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A stale form goes back to its page with an explanation instead of a bare 419.
        $exceptions->render(fn (HttpException $e, Request $request) => PageExpiredResponse::for($e, $request));

        // The same 404 for a record that does not exist and one the token may not see.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => ApiHost::is($request) || $request->expectsJson());
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => ApiHost::is($request) ? response()->json(['message' => 'Not found.'], 404) : null);
    })->create();

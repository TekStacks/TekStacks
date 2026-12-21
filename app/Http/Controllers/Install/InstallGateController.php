<?php

namespace App\Http\Controllers\Install;

use App\Install\ExportUpload;
use App\Install\InstallStep;
use App\Install\InstallSteps;
use App\Install\InstallToken;
use App\Install\RestoreUpload;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The install gate: the page that asks for the install token tekstacks:install printed, and the post that
 * checks it. The right token unlocks the installer for this browser session only; the token itself is never kept, put
 * in a URL or sent back. It is read from the posted form or the X-Install-Token header, never the query string.
 */
class InstallGateController
{
    public const UNLOCKED = 'install.unlocked';

    public const PATH = 'install.path';

    public const NEW = 'new';

    public const RESTORE = 'restore';

    public const IMPORT = 'import';

    /** Wrong tries allowed from one address before it waits. */
    public const TRIES = 5;

    /** How long, in seconds, an address waits once it has used its tries. */
    public const WAIT_SECONDS = 60;

    public function __construct(private readonly InstallToken $token) {}

    /** Every way in takes every step up to file storage: an archive holds only APP_KEY and VAULT_KEY. */
    public function show(Request $request, InstallSteps $steps): View
    {
        if ($request->session()->get(self::UNLOCKED) !== true) {
            return view('install.gate');
        }

        $path = $request->session()->get(self::PATH);
        if ($path === null) {
            return view('install.start');
        }

        return match ($steps->current()) {
            InstallStep::Database => view('install.database'),
            InstallStep::Address => view('install.address', InstallAddressController::proposal($request)),
            InstallStep::Redis => view('install.redis'),
            InstallStep::Mail => view('install.mail'),
            InstallStep::Storage => view('install.storage'),
            InstallStep::Company => match ($path) {
                self::RESTORE => view('install.restore'),
                self::IMPORT => InstallImportController::page($request),
                default => view('install.company'),
            },
        };
    }

    public function start(Request $request, RestoreUpload $backup, ExportUpload $export): RedirectResponse
    {
        $path = $request->post('path');
        if (in_array($path, [self::NEW, self::RESTORE, self::IMPORT], true)) {
            $request->session()->put(self::PATH, $path);
        }
        if ($path === self::NEW || $path === self::IMPORT) {
            $backup->discard($request->session());
        }
        if ($path === self::NEW || $path === self::RESTORE) {
            $export->discard($request->session());
        }

        return redirect('/install');
    }

    /** Back to the three ways in, keeping the steps done and discarding any upload. */
    public function change(Request $request, RestoreUpload $backup, ExportUpload $export): RedirectResponse
    {
        $request->session()->forget(self::PATH);
        $backup->discard($request->session());
        $export->discard($request->session());

        return redirect('/install');
    }

    /**
     * Checks the token. A wrong or expired one re-renders the gate and is logged, with the address and browser it came
     * from but never what was typed. After TRIES wrong tries the address waits WAIT_SECONDS before any token, even the
     * right one, is checked; the count lives in the cache, on files until the install is configured.
     */
    public function unlock(Request $request): RedirectResponse|Response
    {
        $key = 'install-gate:'.$request->ip();
        $limiter = $this->limiter();

        if ($limiter->tooManyAttempts($key, self::TRIES)) {
            $this->logRejection($request, 'throttled');

            return response()->view('install.gate', ['error' => 'Too many tries. Wait '.$limiter->availableIn($key).' seconds, then try again.'], 429);
        }

        $submitted = (string) ($request->post('token') ?? $request->header('X-Install-Token', ''));

        if ($submitted === '' || ! $this->token->verify($submitted)) {
            $limiter->hit($key, self::WAIT_SECONDS);
            $this->logRejection($request, 'wrong or expired');

            return response()->view('install.gate', ['error' => 'That install token is wrong or has expired. Check it and try again, or run php artisan tekstacks:install on the server for a new one.'], 422);
        }

        $limiter->clear($key);
        $request->session()->regenerate();
        $request->session()->put(self::UNLOCKED, true);

        return redirect('/install');
    }

    /**
     * Over the cache store as it is now, files while the installer is open. The app's own limiter is built during
     * boot, before the installer moves the cache to files, so it would still use the configured store, such as a
     * Redis that is not running yet.
     */
    private function limiter(): RateLimiter
    {
        return new RateLimiter(Cache::store());
    }

    /** To the log file, not the audit log: there is no database to write to before the install is configured. */
    private function logRejection(Request $request, string $reason): void
    {
        Log::warning('Install token rejected', [
            'reason' => $reason,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}

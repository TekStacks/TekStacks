<?php

namespace App\Http\Controllers\Install;

use App\Install\ConnectRedis;
use App\Install\InstallStepFailed;
use App\Install\InstallSteps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

/**
 * The installer's optional Redis step: collects the Redis settings, or the skip, and hands them to ConnectRedis.
 * A failure shows the form again with what was typed, except the password, which never comes back to the page.
 */
class InstallRedisController
{
    public const FIELDS = ['host', 'port', 'password'];

    /**
     * The form again, filled with the current Redis when the cache is on it, to point the cache and queue at another
     * server. Only once the database is connected, since skipping moves both onto it.
     */
    public function show(InstallSteps $steps): Response|RedirectResponse
    {
        if (! $steps->databaseDone()) {
            return redirect('/install');
        }
        $values = config('install.configured_cache') === 'redis'
            ? ['host' => (string) config('database.redis.default.host'), 'port' => (string) config('database.redis.default.port')]
            : [];

        return response()->view('install.redis', ['current' => $steps->redisDone(), 'values' => $values]);
    }

    public function store(Request $request, ConnectRedis $connect): RedirectResponse|Response
    {
        $input = $request->only(self::FIELDS);

        try {
            $connect($input);
        } catch (ValidationException $e) {
            // Shared, not passed to the view: each field's error renders inside its <x-field> component.
            View::share('errors', (new ViewErrorBag)->put('default', $e->validator->errors()));

            return response()->view('install.redis', ['values' => $this->shown($input)], 422);
        } catch (InstallStepFailed $e) {
            return response()->view('install.redis', ['values' => $this->shown($input), 'error' => $e->getMessage()], 422);
        }

        return redirect('/install');
    }

    /** Keeps the cache and queue on the database. */
    public function skip(ConnectRedis $connect): RedirectResponse|Response
    {
        try {
            $connect->skip();
        } catch (InstallStepFailed $e) {
            return response()->view('install.redis', ['error' => $e->getMessage()], 422);
        }

        return redirect('/install');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function shown(array $input): array
    {
        return array_map(fn (mixed $value) => is_scalar($value) ? (string) $value : '', array_diff_key($input, ['password' => true]));
    }
}

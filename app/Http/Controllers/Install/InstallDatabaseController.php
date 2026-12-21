<?php

namespace App\Http\Controllers\Install;

use App\Http\Requests\Install\StoreInstallDatabaseRequest;
use App\Install\ConnectDatabase;
use App\Install\InstallStepFailed;
use App\Install\InstallSteps;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * The installer's database step: collects the MariaDB settings and hands them to ConnectDatabase. A field that
 * fails validation redirects back with its message (StoreInstallDatabaseRequest); a connection that fails shows the
 * form again with the alert. Either way what was typed comes back, except the password, which never does.
 */
class InstallDatabaseController
{
    public const FIELDS = ['host', 'port', 'database', 'username', 'password'];

    /** The form again, to point a database that is set up at another server, filled with the current one. */
    public function show(InstallSteps $steps): View
    {
        if (! $steps->databaseDone()) {
            return view('install.database');
        }
        $current = (array) config('database.connections.'.config('database.default'));

        return view('install.database', ['current' => true, 'values' => $this->shown([
            'host' => $current['host'] ?? '',
            'port' => $current['port'] ?? '',
            'database' => $current['database'] ?? '',
            'username' => $current['username'] ?? '',
        ])]);
    }

    public function store(StoreInstallDatabaseRequest $request, ConnectDatabase $connect): RedirectResponse|Response
    {
        $input = $request->only(self::FIELDS);

        try {
            $connect($input);
        } catch (InstallStepFailed $e) {
            return response()->view('install.database', ['values' => $this->shown($input), 'error' => $e->getMessage()], 422);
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

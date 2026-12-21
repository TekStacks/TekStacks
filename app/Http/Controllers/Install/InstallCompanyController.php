<?php

namespace App\Http\Controllers\Install;

use App\Auth\SignIn\SignInGate;
use App\Auth\SignIn\SignInMethod;
use App\Install\FinishInstall;
use App\Install\InstallStepFailed;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

/**
 * The installer's last step: collects the company and its first Admin and hands them to FinishInstall, which
 * creates them and seals the install. Then it signs the Admin in on a new session and shows the hand-off page. A
 * failure shows the form again with what was typed, except the passwords, which never come back to the page.
 */
class InstallCompanyController
{
    public const FIELDS = ['company', 'name', 'email', 'password', 'password_confirmation', 'timezone', 'release_check'];

    public function store(Request $request, FinishInstall $finish): Response
    {
        $input = $request->only(self::FIELDS);

        try {
            $admin = $finish($input);
        } catch (ValidationException $e) {
            // Shared, not passed to the view: each field's error renders inside its <x-field> component.
            View::share('errors', (new ViewErrorBag)->put('default', $e->validator->errors()));

            return response()->view('install.company', ['values' => $this->shown($input)], 422);
        } catch (InstallStepFailed $e) {
            return response()->view('install.company', ['values' => $this->shown($input), 'error' => $e->getMessage()], 422);
        }

        $this->signIn($request, $admin);

        return response()->view('install.done', [
            'company' => $admin->tenant->name,
            'email' => $admin->email,
            'home' => $admin->tenant->url('/'),
        ]);
    }

    /**
     * Signs the Admin in inside their company, through the sign in gate as a new account (no second step, as an
     * accepted invitation), so the sign in is audited there and stamped like any other. The gate moves the session to a
     * new id, and the flag that unlocked the installer is dropped first. The installer kept sessions on files; the
     * session then moves to the driver the install is configured with, which the next request reads it from.
     */
    private function signIn(Request $request, User $admin): void
    {
        $session = $request->session();
        $session->forget(InstallGateController::UNLOCKED);

        app(Tenancy::class)->run($admin->tenant, fn () => app(SignInGate::class)->start($admin, 'web', SignInMethod::signup()));

        // The request's session store is the one saved at the end, so it keeps its data and only its handler moves.
        $configured = config('install.configured_session');
        if (is_array($configured) && $configured['driver'] !== config('session.driver')) {
            config(['session.connection' => $configured['connection']]);
            $session->setHandler(app('session')->driver($configured['driver'])->getHandler());
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function shown(array $input): array
    {
        return array_map(fn (mixed $value) => is_scalar($value) ? (string) $value : '', array_diff_key($input, ['password' => true, 'password_confirmation' => true]));
    }
}

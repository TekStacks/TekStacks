<?php

namespace App\Http\Controllers\Install;

use App\Install\ConnectMail;
use App\Install\InstallStepFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

/**
 * Collects the mail step's SMTP settings, or the skip, for ConnectMail, then sends the test message when an address
 * for it was given. A failure shows the form again with what was typed, except the password, which never comes back
 * to the page.
 */
class InstallMailController
{
    public const FIELDS = ['host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name', 'test_to'];

    public const STATUS = 'install.status';

    public function store(Request $request, ConnectMail $connect): RedirectResponse|Response
    {
        $input = $request->only(self::FIELDS);

        try {
            $connect($input);
        } catch (ValidationException $e) {
            // Shared, not passed to the view: each field's error renders inside its <x-field> component.
            View::share('errors', (new ViewErrorBag)->put('default', $e->validator->errors()));

            return response()->view('install.mail', ['values' => $this->shown($input)], 422);
        } catch (InstallStepFailed $e) {
            return response()->view('install.mail', ['values' => $this->shown($input), 'error' => $e->getMessage()], 422);
        }

        $to = (string) ($input['test_to'] ?? '');
        if ($to === '') {
            return redirect('/install');
        }

        try {
            $connect->sendTest($to);
        } catch (InstallStepFailed $e) {
            return response()->view('install.mail', ['values' => $this->shown($input), 'error' => $e->getMessage()], 422);
        }

        return redirect('/install')->with(self::STATUS, "Test message sent to {$to}.");
    }

    public function skip(ConnectMail $connect): RedirectResponse|Response
    {
        try {
            $connect->skip();
        } catch (InstallStepFailed $e) {
            return response()->view('install.mail', ['error' => $e->getMessage()], 422);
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

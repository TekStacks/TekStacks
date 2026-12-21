<?php

namespace App\Http\Controllers\Install;

use App\Install\ConnectStorage;
use App\Install\InstallStepFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

/** A failure shows the form again with what was typed, except the secret key, which never comes back to the page. */
class InstallStorageController
{
    public const FIELDS = ['endpoint', 'region', 'bucket', 'key', 'secret', 'path_style'];

    public function store(Request $request, ConnectStorage $connect): RedirectResponse|Response
    {
        $input = $request->only(self::FIELDS);
        $input['path_style'] = $request->boolean('path_style') ? '1' : '0';

        try {
            $connect($input);
        } catch (ValidationException $e) {
            // Shared, not passed to the view: each field's error renders inside its <x-field> component.
            View::share('errors', (new ViewErrorBag)->put('default', $e->validator->errors()));

            return response()->view('install.storage', ['values' => $this->shown($input)], 422);
        } catch (InstallStepFailed $e) {
            return response()->view('install.storage', ['values' => $this->shown($input), 'bucketError' => $e->getMessage()], 422);
        }

        return redirect('/install');
    }

    public function local(ConnectStorage $connect): RedirectResponse|Response
    {
        try {
            $connect->local();
        } catch (InstallStepFailed $e) {
            return response()->view('install.storage', ['localError' => $e->getMessage()], 422);
        }

        return redirect('/install');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function shown(array $input): array
    {
        return array_map(fn (mixed $value) => is_scalar($value) ? (string) $value : '', array_diff_key($input, ['secret' => true]));
    }
}

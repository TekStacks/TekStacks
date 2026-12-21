<?php

namespace App\Http\Controllers\Install;

use App\Imports\ImportRefused;
use App\Imports\ImportStopped;
use App\Install\ExportUpload;
use App\Install\FinishImport;
use App\Install\InstallStep;
use App\Install\InstallStepFailed;
use App\Install\InstallSteps;
use App\Install\StartFromExport;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as Views;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class InstallImportController
{
    public const FIELDS = ['company', 'name', 'email', 'password', 'password_confirmation', 'timezone'];

    private const REPORT = 'install.import_report';

    public static function page(Request $request): View
    {
        if (Tenant::query()->exists()) {
            return view('install.import-report', $request->session()->get(self::REPORT, ['company' => null, 'report' => null]));
        }

        return view('install.import');
    }

    public function piece(Request $request, ExportUpload $upload, InstallSteps $steps): JsonResponse
    {
        if (! $this->ready($request, $steps)) {
            return response()->json(['message' => 'This browser is not on the import step. Reload the page.'], 409);
        }

        $offset = filter_var($request->query('offset'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($offset === false) {
            return response()->json(['message' => 'The upload was interrupted. Choose the export and upload it again.'], 422);
        }

        try {
            $received = $upload->append($request->session(), $offset, $request->getContent());
        } catch (InstallStepFailed $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['received' => $received]);
    }

    public function store(Request $request, ExportUpload $upload, StartFromExport $start, InstallSteps $steps): RedirectResponse|Response
    {
        if (! $this->ready($request, $steps)) {
            return redirect('/install');
        }

        $input = $request->only(self::FIELDS);
        $values = $this->shown($input);
        $session = $request->session();
        $archive = $upload->path($session);
        if ($archive === null) {
            return response()->view('install.import', ['values' => $values, 'error' => 'Choose the export to import, then upload it.'], 422);
        }

        // An import that stops halfway deletes the company it started, so it runs on when the browser goes away.
        set_time_limit(0);
        ignore_user_abort(true);

        try {
            $report = $start($archive, $input);
        } catch (ValidationException $e) {
            // Shared, not passed to the view: each field's error renders inside its <x-field> component.
            Views::share('errors', (new ViewErrorBag)->put('default', $e->validator->errors()));

            return response()->view('install.import', ['values' => $values], 422);
        } catch (ImportStopped $e) {
            return response()->view('install.import', ['values' => $values, 'error' => $e->getMessage(), 'report' => ['refused' => $e->report->refused]], 422);
        } catch (ImportRefused|InstallStepFailed $e) {
            return response()->view('install.import', ['values' => $values, 'error' => $e->getMessage()], 422);
        } finally {
            $upload->discard($session);
        }

        $shown = ['company' => $report->tenant?->name, 'report' => $report->toArray()];
        $session->put(self::REPORT, $shown);

        return response()->view('install.import-report', $shown);
    }

    public function finish(Request $request, FinishImport $finish, InstallSteps $steps): RedirectResponse|Response
    {
        if (! $this->ready($request, $steps) || ! Tenant::query()->exists()) {
            return redirect('/install');
        }

        try {
            $company = $finish($request->boolean('release_check'));
        } catch (InstallStepFailed $e) {
            return response()->view('install.import-report', [
                ...$request->session()->get(self::REPORT, ['company' => null, 'report' => null]),
                'error' => $e->getMessage(),
            ], 409);
        }
        $request->session()->invalidate();

        return response()->view('install.import-done', [
            'company' => $company->name,
            'signIn' => $company->url('/login'),
        ]);
    }

    private function ready(Request $request, InstallSteps $steps): bool
    {
        return $request->session()->get(InstallGateController::PATH) === InstallGateController::IMPORT
            && $steps->current() === InstallStep::Company;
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

<?php

namespace App\Http\Controllers\Install;

use App\Backup\RestoreFailed;
use App\Backup\RestoreRefused;
use App\Install\FinishRestore;
use App\Install\InstallStep;
use App\Install\InstallStepFailed;
use App\Install\InstallSteps;
use App\Install\RestoreUpload;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The installer's restore step: takes the archive in pieces, the request body of each one, then restores it through
 * FinishRestore. It opens only to a browser that chose to restore and has finished the database and Redis steps.
 */
class InstallRestoreController
{
    public function piece(Request $request, RestoreUpload $upload, InstallSteps $steps): JsonResponse
    {
        if (! $this->ready($request, $steps)) {
            return response()->json(['message' => 'This browser is not on the restore step. Reload the page.'], 409);
        }

        $offset = filter_var($request->query('offset'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($offset === false) {
            return response()->json(['message' => 'The upload was interrupted. Choose the archive and upload it again.'], 422);
        }

        try {
            $received = $upload->append($request->session(), $offset, $request->getContent());
        } catch (InstallStepFailed $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['received' => $received]);
    }

    /**
     * Restores the uploaded archive. It runs to the end even when the browser goes away, since a restore stopped part
     * way leaves the install half restored. The restore writes the archive's APP_KEY, so the session this browser
     * started on is ended and the self-hoster signs in again.
     */
    public function store(Request $request, RestoreUpload $upload, FinishRestore $finish, InstallSteps $steps): RedirectResponse|Response
    {
        if (! $this->ready($request, $steps)) {
            return redirect('/install');
        }

        $session = $request->session();
        $archive = $upload->path($session);
        if ($archive === null) {
            return response()->view('install.restore', ['error' => 'Choose the archive to restore, then upload it.'], 422);
        }

        if (! $this->gzipped($archive)) {
            $upload->discard($session);

            return response()->view('install.restore', ['error' => 'That file is not a tekstacks:backup archive, which is a .tar.gz file. A zip is a data export: choose Change install type, then Start from a TekStacks export.'], 422);
        }

        set_time_limit(0);
        ignore_user_abort(true);

        try {
            $notes = $finish($archive);
        } catch (RestoreRefused $e) {
            return response()->view('install.restore', ['error' => $e->getMessage().' Nothing was changed.'], 422);
        } catch (RestoreFailed $e) {
            return response()->view('install.restore', ['error' => $e->getMessage().' '.$e->advice()], 500);
        } finally {
            $upload->discard($session);
        }

        $session->invalidate();
        $company = Tenant::query()->oldest('id')->first();

        return response()->view('install.restored', [
            'company' => $company?->name,
            'signIn' => $company?->url('/login') ?? url('/login'),
            'notes' => $notes,
        ]);
    }

    /** Whether the file starts with the gzip magic bytes, as every tekstacks:backup archive does. */
    private function gzipped(string $file): bool
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = fread($handle, 2);
        fclose($handle);

        return $magic === "\x1f\x8b";
    }

    private function ready(Request $request, InstallSteps $steps): bool
    {
        return $request->session()->get(InstallGateController::PATH) === InstallGateController::RESTORE
            && $steps->current() === InstallStep::Company;
    }
}

<?php

namespace App\Jobs;

use App\Imports\ImportSpreadsheet;
use App\Models\ImportBatch;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Facades\CauserResolver;
use Throwable;

/**
 * Imports a queued spreadsheet batch in the company and client it was uploaded in, as the person who uploaded it, who
 * must still be allowed to import. A batch that fails is marked failed with why. The file is deleted when it ends.
 */
class RunSpreadsheetImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $batchId) {}

    public function handle(ImportSpreadsheet $import, Tenancy $tenancy): void
    {
        $batch = ImportBatch::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->with('tenant')->find($this->batchId);
        if (! $batch || $batch->state !== 'queued') {
            return;
        }

        $tenancy->run($batch->tenant, function () use ($batch, $import, $tenancy) {
            $local = null;
            try {
                $tenancy->useOrganization($batch->organization);
                $user = $batch->startedBy ?? throw new AuthorizationException('The person who started this import no longer has an account.');
                CauserResolver::setCauser($user);
                $batch->forceFill(['state' => 'running'])->save();

                $local = tempnam(sys_get_temp_dir(), 'import');
                file_put_contents($local, Storage::disk('imports')->readStream($batch->file));
                $import->run($user, $batch, $local);
            } catch (ValidationException $e) {
                $this->markFailed($batch, collect($e->errors())->flatten()->first());
            } catch (AuthorizationException $e) {
                $this->markFailed($batch, $e->getMessage());
            } catch (Throwable $e) {
                report($e);
                $this->markFailed($batch, 'Something went wrong while reading the file. Try it again.');
            } finally {
                CauserResolver::setCauser(null);
                if ($local !== null) {
                    @unlink($local);
                }
                Storage::disk('imports')->delete($batch->file);
            }
        });
    }

    /** Marks the batch failed when the worker stops it, for a timeout, and deletes its file. */
    public function failed(?Throwable $e): void
    {
        $batch = ImportBatch::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->with('tenant')->find($this->batchId);
        if (! $batch || ! in_array($batch->state, ['queued', 'running'], true)) {
            return;
        }

        app(Tenancy::class)->run($batch->tenant, function () use ($batch) {
            CauserResolver::setCauser($batch->startedBy);
            try {
                $this->markFailed($batch, 'The import took too long and was stopped. Split the file and try again.');
            } finally {
                CauserResolver::setCauser(null);
                Storage::disk('imports')->delete($batch->file);
            }
        });
    }

    private function markFailed(ImportBatch $batch, string $reason): void
    {
        $batch->forceFill(['state' => 'failed', 'failure' => $reason])->save();
    }
}

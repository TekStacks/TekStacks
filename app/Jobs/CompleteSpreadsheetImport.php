<?php

namespace App\Jobs;

use App\Imports\CompleteImport;
use App\Models\ImportBatch;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\Activitylog\Facades\CauserResolver;
use Throwable;

/**
 * Completes a spreadsheet import queued for it, in the company and client it was uploaded in, as the person who asked,
 * who must still be allowed to import. One that cannot be completed goes back to review with why.
 */
class CompleteSpreadsheetImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $batchId, public readonly int $userId) {}

    public function handle(CompleteImport $complete, Tenancy $tenancy): void
    {
        $batch = self::batch($this->batchId);
        if (! $batch || $batch->state !== 'completing') {
            return;
        }

        $tenancy->run($batch->tenant, function () use ($batch, $complete, $tenancy) {
            try {
                $tenancy->useOrganization($batch->organization);
                $user = User::query()->find($this->userId) ?? throw new AuthorizationException('The person who completed this import no longer has an account.');
                CauserResolver::setCauser($user);
                $complete->run($user, $batch);
            } catch (AuthorizationException $e) {
                self::backToReview($batch, $e->getMessage());
            } catch (Throwable $e) {
                report($e);
                self::backToReview($batch, 'Something went wrong while completing the import. Try it again.');
            } finally {
                CauserResolver::setCauser(null);
            }
        });
    }

    /** Puts the import back to review when the worker stops it, for a timeout. */
    public function failed(?Throwable $e): void
    {
        $batch = self::batch($this->batchId);
        if (! $batch || $batch->state !== 'completing') {
            return;
        }

        app(Tenancy::class)->run($batch->tenant, function () use ($batch) {
            CauserResolver::setCauser(User::query()->find($this->userId));
            try {
                self::backToReview($batch, 'Completing the import took too long and was stopped. Try it again.');
            } finally {
                CauserResolver::setCauser(null);
            }
        });
    }

    private static function batch(int $id): ?ImportBatch
    {
        return ImportBatch::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->with('tenant')->find($id);
    }

    private static function backToReview(ImportBatch $batch, string $reason): void
    {
        $batch->forceFill(['state' => 'done', 'failure' => $reason])->save();
    }
}

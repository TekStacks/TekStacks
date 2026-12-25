<?php

namespace App\Console\Commands;

use App\Audit\Audit;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\IncomingUpdate;
use App\Models\Tenant;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes applied and rejected incoming updates resolved, and failed ones that failed, more than KEEP_RESOLVED_DAYS ago,
 * in every company, and logs how many each company lost. Pending updates are never removed, however old. Expires each
 * spreadsheet import still under review that no one has touched for EXPIRES_DAYS: its rows are deleted, logged once on it.
 */
class PruneIncomingUpdates extends Command
{
    protected $signature = 'incoming:prune';

    protected $description = 'Delete applied, rejected and failed incoming updates past their retention, and expire untouched imports';

    public function handle(Tenancy $tenancy): int
    {
        $cutoff = now()->subDays(IncomingUpdate::KEEP_RESOLVED_DAYS);
        $resolved = fn () => IncomingUpdate::withoutGlobalScope(OrganizationScope::class)
            ->whereIn('state', [IncomingUpdate::APPLIED, IncomingUpdate::REJECTED, IncomingUpdate::FAILED])->where('resolved_at', '<', $cutoff);
        $tenants = Tenant::query()->whereIn('id', $resolved()->withoutGlobalScope(TenantScope::class)->select('tenant_id'))->get();

        foreach ($tenants as $tenant) {
            $tenancy->run($tenant, fn () => DB::transaction(function () use ($resolved) {
                $count = $resolved()->delete();
                Audit::record('incoming_update', 'pruned', null, ['count' => $count, 'older_than_days' => IncomingUpdate::KEEP_RESOLVED_DAYS]);
            }));
        }

        $this->expireImports($tenancy);

        return self::SUCCESS;
    }

    /** Expires the spreadsheet imports under review whose batch and rows were last changed before the cutoff. */
    private function expireImports(Tenancy $tenancy): void
    {
        $cutoff = now()->subDays(ImportBatch::EXPIRES_DAYS);
        $scopes = [TenantScope::class, OrganizationScope::class];
        $batches = ImportBatch::withoutGlobalScopes($scopes)->with('tenant')->where('source', 'spreadsheet')->where('state', 'done')->where('updated_at', '<', $cutoff)
            ->whereNotExists(fn ($query) => $query->from('import_rows')->whereColumn('import_rows.import_batch_id', 'import_batches.id')->where('import_rows.updated_at', '>=', $cutoff))
            ->get();

        foreach ($batches as $batch) {
            $tenancy->run($batch->tenant, fn () => DB::transaction(function () use ($batch, $scopes) {
                ImportRow::withoutGlobalScopes($scopes)->where('import_batch_id', $batch->getKey())->delete();
                $batch->forceFill(['state' => 'expired'])->save();
            }));
        }
    }
}

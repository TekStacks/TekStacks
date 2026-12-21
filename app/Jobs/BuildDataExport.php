<?php

namespace App\Jobs;

use App\Audit\Audit;
use App\Exports\CompanyExport;
use App\Exports\ExportCleared;
use App\Models\DataExport;
use App\Notifications\DataExportReady;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Builds a company's export, then emails the Admin who asked a link to download it. An export deleted while it is
 * built stops there: its zip is deleted and nothing is sent.
 */
class BuildDataExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $exportId) {}

    public function handle(CompanyExport $builder, Tenancy $tenancy): void
    {
        $export = DataExport::withoutGlobalScope(TenantScope::class)->with('tenant')->find($this->exportId);
        if (! $export || $export->status !== 'pending') {
            return;
        }

        $tenancy->run($export->tenant, function () use ($export, $builder) {
            try {
                $path = $builder->build($export->tenant, $export);
            } catch (ExportCleared) {
                return;
            } catch (\Throwable $e) {
                report($e);
                $export->forceFill(['status' => 'failed', 'completed_at' => now()])->save();

                return;
            }
            if ($this->cleared($export, $path)) {
                return;
            }
            $export->forceFill([
                'status' => 'ready', 'path' => $path, 'size' => Storage::disk('exports')->size($path),
                'completed_at' => now(), 'expires_at' => now()->addDays(DataExport::KEEP_DAYS),
            ])->save();
            if ($this->cleared($export, $path)) {
                return;
            }
            Audit::record('settings', 'data_export_ready', $export->tenant, ['export' => $export->public_id]);
            $export->requestedBy?->notify(new DataExportReady($export));
        });
    }

    /** Whether the export was deleted while it was built; if so its zip is deleted too. */
    private function cleared(DataExport $export, string $path): bool
    {
        if (DataExport::query()->whereKey($export->getKey())->exists()) {
            return false;
        }
        Storage::disk('exports')->delete($path);

        return true;
    }
}

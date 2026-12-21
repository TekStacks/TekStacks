<?php

namespace App\Exports;

use App\Audit\Audit;
use App\Models\DataExport;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes every data export of one company, its zip and its row, whatever its status, so the company can ask for a
 * new one at once. Records one entry with the count.
 */
final class ClearDataExports
{
    /** @return int how many exports were deleted */
    public function __invoke(Tenant $tenant): int
    {
        return app(Tenancy::class)->run($tenant, function () use ($tenant) {
            $exports = DataExport::query()->get();
            if ($exports->isEmpty()) {
                return 0;
            }

            Storage::disk('exports')->delete($exports->pluck('path')->filter()->all());
            // One entry for the run rather than one per row: a query delete fires no model events.
            DataExport::query()->whereKey($exports->modelKeys())->delete();
            Audit::record('settings', 'data_exports_cleared', $tenant, ['count' => $exports->count()]);

            return $exports->count();
        });
    }
}

<?php

namespace App\Console\Commands;

use App\Models\DataExport;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Deletes exports whose download time is up. Runs hourly. */
class PruneDataExports extends Command
{
    protected $signature = 'exports:prune';

    protected $description = 'Delete data exports past their expiry';

    public function handle(): int
    {
        DataExport::withoutGlobalScope(TenantScope::class)->where('status', 'ready')->where('expires_at', '<=', now())
            ->each(function (DataExport $export) {
                if ($export->path) {
                    Storage::disk('exports')->delete($export->path);
                }
                $export->forceFill(['status' => 'expired', 'path' => null])->save();
            });

        return self::SUCCESS;
    }
}

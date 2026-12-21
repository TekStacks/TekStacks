<?php

namespace App\Console\Commands;

use App\Audit\Audit;
use App\Exports\ClearDataExports as ClearExports;
use App\Models\DataExport;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;

/** Deletes every data export of one company, after listing them and asking, so it can export again at once. */
class ClearDataExports extends Command
{
    protected $signature = 'exports:clear {company : The company\'s subdomain} {--force : Delete without asking}';

    protected $description = 'Delete every data export of one company, so it can export again';

    public function handle(ClearExports $clear): int
    {
        $tenant = Tenant::where('slug', $this->argument('company'))->first();
        if ($tenant === null) {
            $this->error('No company has that subdomain.');
            $this->line('Subdomains: '.Tenant::query()->orderBy('slug')->pluck('slug')->implode(', '));

            return self::FAILURE;
        }

        $rows = app(Tenancy::class)->run($tenant, fn () => DataExport::query()->latest('id')->get()
            ->map(fn (DataExport $export) => [$export->created_at->local()->toDayDateTimeString(), $export->status])->all());
        if ($rows === []) {
            $this->info("{$tenant->name} has no data exports.");

            return self::SUCCESS;
        }

        $this->line("{$tenant->name} has ".count($rows).' data '.str('export')->plural(count($rows)).':');
        $this->table(['Asked for', 'Status'], $rows);
        if (! $this->option('force') && ! $this->confirm('Delete them?')) {
            $this->info('Nothing was deleted.');

            return self::SUCCESS;
        }

        $count = Audit::as('console', fn () => $clear($tenant));
        $this->info("Deleted {$count} data ".str('export')->plural($count).". {$tenant->name} can export again.");

        return self::SUCCESS;
    }
}

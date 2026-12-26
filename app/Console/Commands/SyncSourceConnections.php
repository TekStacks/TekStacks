<?php

namespace App\Console\Commands;

use App\Imports\SyncDueConnections;
use Illuminate\Console\Command;

/** Queues a sync of every connection to an outside source that is due for one, in every company. */
class SyncSourceConnections extends Command
{
    protected $signature = 'sources:sync';

    protected $description = 'Sync the connections to outside sources that are due for a sync';

    public function handle(SyncDueConnections $sync): int
    {
        $this->info("Queued {$sync()} syncs.");

        return self::SUCCESS;
    }
}

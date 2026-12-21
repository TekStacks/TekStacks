<?php

namespace App\Console\Commands;

use App\Models\EmailSuppression;
use Illuminate\Console\Command;

/** Lets an address be mailed again, once the reason it bounced is fixed. */
class UnsuppressEmail extends Command
{
    protected $signature = 'mail:unsuppress {email}';

    protected $description = 'Remove an address from the email suppression list';

    public function handle(): int
    {
        $suppression = EmailSuppression::where('email', strtolower(trim($this->argument('email'))))->first();

        if ($suppression === null) {
            $this->warn('That address is not suppressed.');

            return self::FAILURE;
        }

        $suppression->delete();
        $this->info("{$suppression->email} can be mailed again (it was suppressed for {$suppression->reason}).");

        return self::SUCCESS;
    }
}

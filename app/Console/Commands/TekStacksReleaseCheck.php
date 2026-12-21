<?php

namespace App\Console\Commands;

use App\Install\ReleaseCheck;
use Illuminate\Console\Command;

class TekStacksReleaseCheck extends Command
{
    protected $signature = 'tekstacks:release-check';

    protected $description = 'Ask whether a newer TekStacks release is out, when the release check is on';

    public function handle(ReleaseCheck $check): int
    {
        $check->check();

        return self::SUCCESS;
    }
}

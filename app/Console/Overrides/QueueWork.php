<?php

namespace App\Console\Overrides;

use Illuminate\Queue\Console\WorkCommand;

class QueueWork extends WorkCommand
{
    use RefusesOlderCode;

    public function handle()
    {
        return $this->refusedAsDowngrade() ? self::FAILURE : parent::handle();
    }
}

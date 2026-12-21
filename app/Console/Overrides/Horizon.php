<?php

namespace App\Console\Overrides;

use Laravel\Horizon\Console\HorizonCommand;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;

class Horizon extends HorizonCommand
{
    use RefusesOlderCode;

    public function handle(MasterSupervisorRepository $masters)
    {
        return $this->refusedAsDowngrade() ? self::FAILURE : parent::handle($masters);
    }
}

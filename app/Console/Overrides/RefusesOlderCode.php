<?php

namespace App\Console\Overrides;

use App\Install\DowngradeCheck;

trait RefusesOlderCode
{
    private function refusedAsDowngrade(): bool
    {
        $refusal = app(DowngradeCheck::class)->refusal();
        if ($refusal === null) {
            return false;
        }

        $this->components->error($refusal);

        return true;
    }
}

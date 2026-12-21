<?php

namespace App\Imports;

final class ImportStopped extends ImportRefused
{
    public function __construct(string $message, public readonly ImportReport $report)
    {
        parent::__construct($message);
    }
}

<?php

namespace App\Services\Checks\Registry;

use Illuminate\Http\Client\Response;
use RuntimeException;

/** IANA's list of RDAP servers answered with something other than the list. */
final class BootstrapUnavailable extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct("IANA's RDAP list answered with status {$response->status()}");
    }
}

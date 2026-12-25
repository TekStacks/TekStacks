<?php

namespace App\Services\Checks\Registry;

use Iodev\Whois\Exceptions\ConnectionException;

/** A host that was not contacted, because it is not one a lookup may connect to. */
final class RefusedHost extends ConnectionException
{
    public function __construct(public readonly string $host)
    {
        parent::__construct("{$host} has no public address");
    }
}

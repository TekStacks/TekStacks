<?php

namespace App\Writes;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A write refused because of the record's state, not its input ("This equipment is disposed."): a 409. */
final class Conflict extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(409, $message);
    }
}

<?php

namespace App\Tenancy;

use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;

/** Refuses a write, from inside a client, to a record of the company's own that every client only reads. */
final class ReadOnlyInClient extends AuthorizationException
{
    public function __construct(Organization $owner)
    {
        parent::__construct(self::reason($owner));
    }

    /** Why the record cannot be changed here, and where it can. */
    public static function reason(Organization $owner): string
    {
        return "This belongs to {$owner->name}. It can be read in every client and changed only in {$owner->name}.";
    }
}

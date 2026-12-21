<?php

namespace App\Events;

use App\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A company is being deleted (CompanyDeleter), inside the deletion's transaction with foreign keys off, before its
 * rows go. Packages clear what they keep about it outside its tenant_id tables. $details are what the deletion was
 * given for its audit entry (CompanyDeleter::delete()), so a package can act on a choice made where it was asked.
 *
 * @api
 */
class CompanyDeleting
{
    use Dispatchable;

    /** @param  array<string, mixed>  $details */
    public function __construct(public readonly Tenant $tenant, public readonly array $details = []) {}
}

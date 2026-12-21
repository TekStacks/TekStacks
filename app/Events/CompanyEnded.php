<?php

namespace App\Events;

use App\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

/** A company's service stopped: paused (expired), held or left pending. Modules end what its people had open. */
class CompanyEnded
{
    use Dispatchable;

    public function __construct(public readonly Tenant $tenant) {}
}

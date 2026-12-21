<?php

namespace App\Events;

use App\Models\Employee;
use Illuminate\Foundation\Events\Dispatchable;

/** An employee's email address changed, by whichever path. Modules end what was tied to the old address. */
class EmployeeEmailChanged
{
    use Dispatchable;

    public function __construct(public readonly Employee $employee) {}
}

<?php

namespace App\Events;

use App\Models\Employee;
use Illuminate\Foundation\Events\Dispatchable;

/** An employee was marked as left, by hand, a directory sync or anything else. Modules end what the person had open. */
class EmployeeLeft
{
    use Dispatchable;

    public function __construct(public readonly Employee $employee) {}
}

<?php

namespace App\Demo;

use App\Models\Tenant;

/**
 * A package's demo seeder that sets up a demo company as soon as it signs up, before the core builds its records: the
 * billing package puts it on its plan, so the core's writes run with the plan's features in force. Implemented beside
 * DemoSeeder; demo:seed calls it on every registered seeder that has it.
 *
 * @api
 */
interface DemoSignUp
{
    /** Called with no tenant set, right after sign up, once manages_clients and the settings are saved. */
    public function signedUp(Tenant $tenant): void;
}

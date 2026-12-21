<?php

namespace App\Demo;

use Symfony\Component\Console\Input\InputOption;

/**
 * A package's demo seeder that takes options of its own on demo:seed, read back from DemoCompany::$command.
 * Implemented beside DemoSeeder; demo:seed adds the options of every registered seeder that has it.
 *
 * @api
 */
interface DemoOptions
{
    /** @return list<InputOption> */
    public function options(): array;
}

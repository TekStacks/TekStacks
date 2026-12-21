<?php

namespace App\Demo;

/**
 * The demo seeders packages add. demo:seed runs each, in the order they were added, after the core has built a demo
 * company, and demo:shots puts their shots after the core's (App\Demo\DemoSeeder).
 *
 * @api
 */
final class DemoRegistry
{
    /** @var list<DemoSeeder> */
    private array $seeders = [];

    public function add(DemoSeeder $seeder): static
    {
        $this->seeders[] = $seeder;

        return $this;
    }

    /** @return list<DemoSeeder> in the order they were added */
    public function all(): array
    {
        return $this->seeders;
    }
}

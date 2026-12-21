<?php

namespace App\Console\Commands;

use App\Demo\Demo;
use App\Models\Tenant;
use Illuminate\Console\Command;

/** Puts the public demo back: both demo companies are removed and seeded again. */
class DemoReset extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Seed the public demo companies again (demo instance only)';

    public function handle(): int
    {
        if (! Demo::active()) {
            $this->error('Only on the demo instance: set DEMO_MODE=true in its .env.');

            return self::FAILURE;
        }

        // A second lock against DEMO_MODE set on the customer site by mistake: the demo instance holds only the demo
        // companies, so any other company means this is not the demo and nothing is removed.
        $others = Tenant::whereNotIn('slug', array_keys(Demo::companies()))->pluck('slug');
        if ($others->isNotEmpty()) {
            $this->error('Refused: this instance has companies besides the demo ones ('.$others->take(5)->implode(', ').'), so it is not the demo.');

            return self::FAILURE;
        }

        // Visitors see "being reset" instead of a company half removed.
        Demo::startResetting();

        try {
            $code = $this->call('demo:seed', ['--fresh' => true]);
        } finally {
            Demo::finishResetting();
        }

        return $code === self::SUCCESS ? self::SUCCESS : self::FAILURE;
    }
}

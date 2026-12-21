<?php

namespace App\Console\Commands;

use App\Install\Caddyfile;
use Illuminate\Console\Command;

class TekStacksCaddyfile extends Command
{
    protected $signature = 'tekstacks:caddyfile
        {path : Where to write the config}
        {--data=/data : The data root, which holds your own certificate}';

    protected $description = 'Write the Docker image\'s Caddy config for the address and TLS mode in .env, and print the HTTPS address it serves';

    public function handle(Caddyfile $caddyfile): int
    {
        $config = $caddyfile->render(config('app.url'), config('install.tls'), (string) $this->option('data'));

        if (@file_put_contents((string) $this->argument('path'), $config) === false) {
            $this->error('Could not write '.$this->argument('path').'.');

            return self::FAILURE;
        }

        if ($caddyfile->warning !== null) {
            $this->output->getErrorStyle()->warning($caddyfile->warning);
        }
        if ($caddyfile->address !== null) {
            $this->line($caddyfile->address);
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Install\FirstBootEnv;
use Illuminate\Console\Command;
use RuntimeException;

class TekStacksFirstBoot extends Command
{
    protected $signature = 'tekstacks:first-boot
        {--mariadb= : The bundled MariaDB\'s password file, when the stack runs it}
        {--redis= : The bundled Redis\'s config file, when the stack runs it}
        {--reverb : Turn broadcasting on, through the stack\'s reverb service}';

    protected $description = 'Write the keys and the bundled servers\' settings into .env wherever they are missing';

    public function handle(FirstBootEnv $env): int
    {
        try {
            $written = $env->apply($this->option('mariadb') ?: null, $this->option('redis') ?: null, (bool) $this->option('reverb'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($written !== []) {
            $this->info('Wrote '.implode(', ', $written).' to '.$env->path().'. Keep a copy of it somewhere safe: encrypted data cannot be read without its keys.');
        }

        return self::SUCCESS;
    }
}

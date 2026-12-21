<?php

namespace App\Install;

use App\Mail\MailEnvFile;
use Dotenv\Dotenv;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

/**
 * The first unfinished installer step, worked out from the install itself and never stored, so closing the
 * browser part way and unlocking again picks up where the install stands.
 */
class InstallSteps
{
    public function __construct(private readonly InstallState $state, private readonly Migrator $migrator, private readonly MailEnvFile $mail) {}

    public function current(): InstallStep
    {
        return match (true) {
            ! $this->databaseDone() => InstallStep::Database,
            TlsMode::tryFrom((string) config('install.tls')) === null => InstallStep::Address,
            ! $this->redisDone() => InstallStep::Redis,
            ! $this->mailDone() => InstallStep::Mail,
            ! $this->storageDone() => InstallStep::Storage,
            default => InstallStep::Company,
        };
    }

    /**
     * The cache is configured on anything but the files the minimal .env starts on: Redis when the step connected it,
     * the database when it was skipped, or whatever .env or the server's environment set before the installer ran.
     */
    public function redisDone(): bool
    {
        return config('install.configured_cache') !== 'file';
    }

    /**
     * The step writes MAIL_MAILER whether it saves or skips, while the minimal .env already holds MAIL_ENABLED=false.
     * Mail the server's own environment sets needs no step, since .env would change nothing.
     */
    private function mailDone(): bool
    {
        if ($this->mail->fromServer() !== []) {
            return true;
        }
        $path = $this->mail->path();

        return is_file($path) && array_key_exists('MAIL_MAILER', Dotenv::parse((string) file_get_contents($path)));
    }

    private function storageDone(): bool
    {
        return filled(config('filesystems.files_disk'));
    }

    /** A database is configured, and every migration the core and the installed packages ship has run on it. */
    public function databaseDone(): bool
    {
        if (! $this->state->configured()) {
            return false;
        }

        try {
            if (! $this->migrator->repositoryExists()) {
                return false;
            }
            $files = $this->migrator->getMigrationFiles([database_path('migrations'), ...$this->migrator->paths()]);

            return array_diff(array_keys($files), $this->migrator->getRepository()->getRan()) === [];
        } catch (Throwable) {
            return false;
        }
    }
}

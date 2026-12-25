<?php

namespace App\Install;

use App\Support\OutboundFailure;
use PDO;
use PDOException;

/**
 * Whether the installer can reach a MariaDB server and sign in to a database on it: a PDO connection of its own with a short timeout, changing no configuration. Each failure
 * says what to fix, and never repeats the password.
 */
class DatabaseProbe
{
    public const TIMEOUT_SECONDS = 5;

    /**
     * Connects and returns the connection, which the installer then asks whether the database is empty.
     *
     * @throws InstallStepFailed When the server cannot be reached or refuses the account or the database.
     */
    public function connect(string $host, int $port, string $database, string $username, ?string $password): PDO
    {
        try {
            return new PDO("mysql:host={$host};port={$port};dbname={$database}", $username, $password, [
                PDO::ATTR_TIMEOUT => self::TIMEOUT_SECONDS,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (PDOException $e) {
            OutboundFailure::log('Installer database check failed', $e, ['host' => $host, 'port' => $port, 'database' => $database, 'username' => $username], [$password]);

            throw new InstallStepFailed($this->explain($e, $host, $port, $database));
        }
    }

    private function explain(PDOException $e, string $host, int $port, string $database): string
    {
        $code = (int) ($e->errorInfo[1] ?? $e->getCode());

        return match ($code) {
            1049 => "The server at {$host}:{$port} accepted the account, but it has no database named {$database}. Create it first, or fix the name.",
            1044 => "The server at {$host}:{$port} accepted the account, but it may not use the database {$database}. Grant it access, or fix the name.",
            1045 => "The server at {$host}:{$port} refused that user and password. Check them and try again.",
            default => "Could not reach a database server at {$host}:{$port}. Check the host and port, and that the server is running. (".$this->driverMessage($e).')',
        };
    }

    /** The driver's own words without the SQLSTATE prefix. The driver never repeats a password. */
    private function driverMessage(PDOException $e): string
    {
        return trim((string) preg_replace('/^SQLSTATE\[\w+\]\s*(\[\d+\]\s*)?/', '', $e->getMessage()));
    }
}

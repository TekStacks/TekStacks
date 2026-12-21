<?php

namespace App\Install;

use App\Modules\CoreVersion;
use App\Support\EnvFile;
use RuntimeException;

/**
 * What the server needs before the installer can run, checked by tekstacks:install: the PHP version, the extensions,
 * the paths TekStacks writes, and a readable VERSION file. It reports; the command decides what a failure stops.
 */
class Preflight
{
    /** The lowest PHP the locked dependencies install on, which the Self-hosting requirements state as 8.4. */
    public const MINIMUM_PHP = '8.4.1';

    /**
     * The extensions the core needs: Laravel's own, pdo_mysql for MariaDB, intl for Filament, pcntl and posix for
     * Horizon, imagick for record photos, and the ones spreadsheet export, PDF and the Vault's libraries load. Redis is
     * optional (the lite profile runs without it), so it is not here.
     */
    public const EXTENSIONS = [
        'bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'iconv', 'imagick', 'intl', 'mbstring', 'openssl', 'pcntl',
        'pdo_mysql', 'posix', 'session', 'simplexml', 'sodium', 'tokenizer', 'xmlreader', 'zip',
    ];

    /**
     * @param  list<string>  $extensions
     */
    public function __construct(
        private readonly string $minimumPhp = self::MINIMUM_PHP,
        private readonly array $extensions = self::EXTENSIONS,
    ) {}

    /**
     * Every check in order, each with whether it passed and what it found.
     *
     * @return list<array{check: string, passed: bool, detail: string}>
     */
    public function run(): array
    {
        $results = [$this->result('PHP '.$this->minimumPhp.' or newer', version_compare(PHP_VERSION, $this->minimumPhp, '>='), 'PHP '.PHP_VERSION)];

        foreach ($this->extensions as $extension) {
            $loaded = extension_loaded($extension);
            $results[] = $this->result("PHP extension {$extension}", $loaded, $loaded ? 'loaded' : 'not loaded');
        }

        foreach (['storage', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $path) {
            $writable = is_dir(base_path($path)) && is_writable(base_path($path));
            $results[] = $this->result("Writable {$path}", $writable, $writable ? 'writable' : base_path($path).' cannot be written');
        }

        // The file .env names, so a link (the Docker image's, into its data root) is checked where it is written.
        $env = EnvFile::target(app()->environmentFilePath());
        $writable = file_exists($env) ? is_writable($env) : is_writable(dirname($env));
        $results[] = $this->result('Writable .env', $writable, $writable ? (file_exists($env) ? 'writable' : 'not there yet, the installer makes it') : $env.' cannot be written');

        try {
            $results[] = $this->result('VERSION readable', true, CoreVersion::fromFile(base_path('VERSION'))->version);
        } catch (RuntimeException $e) {
            $results[] = $this->result('VERSION readable', false, $e->getMessage());
        }

        return $results;
    }

    /**
     * What the web server must be able to write, and why. Only the path and the reason: who owns what differs from
     * server to server.
     *
     * @return array<string, string>
     */
    public function webWritablePaths(): array
    {
        return [
            base_path('.env') => 'the browser installer saves your settings there',
            storage_path() => 'TekStacks writes logs, cache, sessions and uploaded files there',
            base_path('bootstrap/cache') => 'TekStacks writes its compiled configuration there',
        ];
    }

    /**
     * @return array{check: string, passed: bool, detail: string}
     */
    private function result(string $check, bool $passed, string $detail): array
    {
        return ['check' => $check, 'passed' => $passed, 'detail' => $detail];
    }
}

<?php

namespace App\Modules;

use Composer\Semver\Semver;
use RuntimeException;

/**
 * The running TekStacks core's version, which packages declare a range against (Module::coreVersion()).
 *
 * It is read from the VERSION file at the repo root, which is written on every release.
 *
 * @api
 */
final readonly class CoreVersion
{
    /** Where releases are published: a placeholder until the public repo exists. */
    public const RELEASES_URL = 'https://github.com/TekStacks/TekStacks/releases/tag/';

    public function __construct(public string $version) {}

    /** This version's release page: release tags are v-prefixed. */
    public function releaseUrl(): string
    {
        return self::RELEASES_URL.'v'.$this->version;
    }

    /**
     * The version in a VERSION file: one plain `X.Y.Z`, surrounding whitespace ignored.
     *
     * @throws RuntimeException When the file is missing or does not hold a plain `X.Y.Z`.
     */
    public static function fromFile(string $path): self
    {
        if (! is_readable($path)) {
            throw new RuntimeException("The TekStacks core version could not be read: {$path} is missing.");
        }

        $version = trim((string) file_get_contents($path));

        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new RuntimeException("The TekStacks core version could not be read: {$path} must hold a plain X.Y.Z version.");
        }

        return new self($version);
    }

    /**
     * Whether this version is inside a Composer constraint such as `^1.10`.
     */
    public function satisfies(string $constraint): bool
    {
        return Semver::satisfies($this->version, $constraint);
    }
}

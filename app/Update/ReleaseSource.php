<?php

namespace App\Update;

use RuntimeException;

interface ReleaseSource
{
    /**
     * Leaves the running code unchanged. A null version asks for the newest release.
     *
     * @throws RuntimeException
     */
    public function fetch(?string $version): string;

    /** @throws RuntimeException */
    public function install(string $version): void;
}

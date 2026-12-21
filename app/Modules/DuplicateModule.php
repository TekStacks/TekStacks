<?php

namespace App\Modules;

use RuntimeException;

/**
 * Thrown when a package registers under a key another package already holds. Thrown from the package's provider, it
 * stops boot: two packages claiming one key is an installation mistake, never something to pick a winner for.
 *
 * @api
 */
final class DuplicateModule extends RuntimeException {}

<?php

namespace App\Imports;

use RuntimeException;

/**
 * Thrown by an adapter's fetch, after the pages it could read, when it cannot fetch the rest. What it handed over is
 * still proposed, nothing is proposed as gone, and the sync then fails with this reason.
 *
 * @api
 */
class Incomplete extends RuntimeException {}

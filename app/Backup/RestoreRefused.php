<?php

namespace App\Backup;

use RuntimeException;

/** A restore that stopped before it changed anything. Its message says why and is safe to show the self-hoster. */
class RestoreRefused extends RuntimeException {}

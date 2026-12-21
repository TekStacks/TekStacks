<?php

namespace App\Imports;

use RuntimeException;

/** Its message is safe to show the person importing. */
class ImportRefused extends RuntimeException {}

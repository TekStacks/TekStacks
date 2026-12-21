<?php

namespace App\Exports;

use RuntimeException;

/** The export was deleted while it was being built, so its zip is not stored. */
final class ExportCleared extends RuntimeException {}

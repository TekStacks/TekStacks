<?php

namespace App\Imports;

use RuntimeException;

/** Its message is shown to the person importing, so it says what is wrong with the row and never repeats a cell. */
final class CellRefused extends RuntimeException {}

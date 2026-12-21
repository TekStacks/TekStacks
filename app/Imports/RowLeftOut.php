<?php

namespace App\Imports;

use RuntimeException;

/** Not a refusal: the row does not count toward the refused row limit. */
final class RowLeftOut extends RuntimeException {}

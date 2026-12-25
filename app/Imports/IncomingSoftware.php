<?php

namespace App\Imports;

use App\Models\Software;

/** Software as a row carries it: its category by its key or its name. */
final class IncomingSoftware extends IncomingRecords
{
    public const CHOICES = ['category' => Software::CATEGORIES];
}

<?php

namespace App\Imports;

use App\Models\Vlan;

/** VLANs as a row carries them, matched by their number at their location. */
final class IncomingVlans extends IncomingPlacedRecords
{
    public const KEY = 'number';

    protected static function model(): string
    {
        return Vlan::class;
    }
}

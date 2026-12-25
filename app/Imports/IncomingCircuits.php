<?php

namespace App\Imports;

use App\Models\Circuit;

/**
 * Circuits as a row carries them: their provider and the locations of their ends by name, their kind and status by key
 * or name, the day they were installed as a day and their cost as a number.
 */
final class IncomingCircuits extends IncomingRecords
{
    public const LISTS = ['vendor' => ['vendors', 'vendor_id'], 'a_location' => ['locations', 'a_location_id'], 'z_location' => ['locations', 'z_location_id']];

    public const CHOICES = ['kind' => Circuit::KINDS, 'status' => Circuit::STATUSES];

    public const DATES = ['installed_on'];

    public const NUMBERS = ['monthly_cost'];
}

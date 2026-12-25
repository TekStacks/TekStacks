<?php

namespace App\Imports;

use App\Models\Service;

/** Services as a row carries them: their vendor by name, their kind, term and status by key or name, and dates as days. */
final class IncomingServices extends IncomingRecords
{
    public const LISTS = ['vendor' => ['vendors', 'vendor_id']];

    public const CHOICES = ['kind' => Service::KINDS, 'term' => Service::TERMS, 'status' => Service::STATUSES];

    public const DATES = ['purchased_on', 'expires_on'];

    public const NUMBERS = ['cost', 'quantity'];
}

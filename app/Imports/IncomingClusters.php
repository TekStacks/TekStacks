<?php

namespace App\Imports;

use App\Models\Cluster;

/** Clusters as a row carries them: their location by name and their platform by key or name. */
final class IncomingClusters extends IncomingRecords
{
    public const LISTS = ['location' => ['locations', 'location_id']];

    public const CHOICES = ['platform' => Cluster::PLATFORMS];
}

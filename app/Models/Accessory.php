<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\IsOrganizationList;
use Illuminate\Database\Eloquent\Model;

/** Something handed out with equipment: a charger, a dock, a bag. */
class Accessory extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'acc';

    use IsOrganizationList;
}

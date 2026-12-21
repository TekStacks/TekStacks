<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Where people dragged a client's circuit map's locations to: positions by
 * node, a location's public id or "internet". No row, or no position for a node, means the automatic layout places it.
 */
class CircuitMap extends Model
{
    use Audited;
    use BelongsToOrganization;

    protected $fillable = ['positions'];

    protected function casts(): array
    {
        return ['positions' => 'array'];
    }
}

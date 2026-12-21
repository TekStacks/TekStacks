<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Model;

/**
 * An installed package's platform wide state, keyed by the package's key. Addressed by that key on the
 * admin site and in a self-hosted company's Settings, so it has no public_id. Written only by App\Admin\Packages;
 * enabling and disabling are audited by the model.
 */
class Package extends Model
{
    use Audited;

    protected $fillable = ['key', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\IsOrganizationList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'dep';

    use IsOrganizationList;

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}

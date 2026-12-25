<?php

namespace App\Models\Concerns;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A flat list kept per organization (locations, departments). Entries are
 * archived, so whatever points at them keeps its name; only one nothing
 * points at is ever deleted.
 *
 * @mixin Model
 */
trait IsOrganizationList
{
    use Audited;
    use BelongsToOrganization;

    public function initializeIsOrganizationList(): void
    {
        $this->mergeFillable(['name']);
        $this->mergeCasts(['archived_at' => 'datetime']);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * The entry with this name, created when missing. For imports, where a
     * department typed in a spreadsheet should simply exist afterwards.
     */
    public static function named(string $name): static
    {
        return static::firstOrCreate(['name' => trim($name)]);
    }
}

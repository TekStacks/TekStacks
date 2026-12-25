<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's named connection to an outside source (`source`, a key in Sources), holding the credentials it signs in
 * with, the client its records land in (none: someone picks one on each record), and whether what it sends is
 * applied as it arrives (`auto_apply`, off to start). The credentials are encrypted, and are never shown on a page or
 * written to the log.
 */
class SourceConnection extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'src';

    protected $hidden = ['credentials'];

    protected $attributes = ['auto_apply' => false];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'auto_apply' => 'boolean'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return Builder<IncomingUpdate> the updates it sent that are still waiting, failed ones among them, in every client and with none */
    public function pendingUpdates(): Builder
    {
        return IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereIn('state', IncomingUpdate::OPEN)
            ->whereIn('import_batch_id', ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('source_connection_id', $this->getKey())->select('id'));
    }
}

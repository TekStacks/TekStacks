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
 * with, the client its records land in (none in a company that does not manage clients, or until one is picked), and
 * whether what it sends is applied as it arrives (`auto_apply`, off to start), when it last synced, when a sync of it
 * last started, since when one is running, why its last sync failed, how many syncs in a row have failed and whether that was told. The
 * credentials are encrypted, and are never shown on a page or written to the log; the sync times and failures are
 * logged as the sync itself, synced or failed.
 */
class SourceConnection extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'src';

    /** How long a sync is taken to be running, after which one that never finished no longer blocks the next. */
    public const SYNC_TIMEOUT_MINUTES = 60;

    protected $hidden = ['credentials'];

    /** @var list<string> */
    protected array $auditExcept = ['last_synced_at', 'last_attempted_at', 'sync_started_at', 'last_error', 'sync_failures', 'failure_notice_sent'];

    protected $attributes = ['auto_apply' => false, 'sync_failures' => 0, 'failure_notice_sent' => false];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'auto_apply' => 'boolean', 'last_synced_at' => 'datetime', 'last_attempted_at' => 'datetime', 'sync_started_at' => 'datetime', 'sync_failures' => 'integer', 'failure_notice_sent' => 'boolean'];
    }

    /** Whether a sync of it is queued or running. */
    public function isSyncing(): bool
    {
        return $this->sync_started_at !== null && $this->sync_started_at->gt(now()->subMinutes(self::SYNC_TIMEOUT_MINUTES));
    }

    /**
     * Narrows to the connections a sync of which is queued or running.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSyncing(Builder $query): void
    {
        $query->where('sync_started_at', '>', now()->subMinutes(self::SYNC_TIMEOUT_MINUTES));
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Whether it collects nothing until its client is picked: it has none, in a company that manages clients. */
    public function needsClient(): bool
    {
        return $this->organization_id === null && $this->tenant->managesClients();
    }

    /** Why it collects nothing while it needs a client. */
    public function needsClientReason(): string
    {
        return "{$this->name} collects nothing until its client is picked on the Sources page.";
    }

    /** @return Builder<IncomingUpdate> the updates it sent that are still waiting, failed ones among them, in every client and with none */
    public function pendingUpdates(): Builder
    {
        return IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereIn('state', IncomingUpdate::OPEN)
            ->whereIn('import_batch_id', ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('source_connection_id', $this->getKey())->select('id'));
    }
}

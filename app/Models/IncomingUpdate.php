<?php

namespace App\Models;

use App\Audit\Audited;
use App\Imports\RecordTypes;
use App\Imports\RecordWriters;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationOptional;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A new record, the changed fields of a matched one, or a record to end (`STATUS`, a person left or a service
 * canceled), that a source proposed, or one that reverses an applied update when its batch is undone: the old values
 * put back (undo, where `applied` holds the value the batch wrote beside each field's old and new), or a record the
 * batch created deleted (delete, `values` holding what it has). `values` holds each field's old and new value
 * ({field: {old, new}}). Its `state` is pending, failed (with the `reason`; `resolved_at` is when it failed), applied or
 * rejected. One left waiting by a connection with no client has none, and shows in no client's list until
 * the connection's client is picked. Read across every client, one for a record no client owns can be applied as it is.
 */
class IncomingUpdate extends Model implements OrganizationOptional
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'inc';

    /** The values it proposes, some of them secret, are left out of its entries. */
    protected array $auditExcept = ['values'];

    /**
     * The kind of an update that ends a record a full sync no longer sends, with its type's ending status. It is never
     * auto-applied.
     */
    public const STATUS = 'status';

    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    public const FAILED = 'failed';

    /** The states in which an update can still be applied or rejected. */
    public const OPEN = [self::PENDING, self::FAILED];

    /** Days an applied, rejected or failed update is kept before the daily prune removes it. */
    public const KEEP_RESOLVED_DAYS = 90;

    protected $attributes = ['state' => self::PENDING];

    protected function casts(): array
    {
        return ['values' => 'array', 'resolved_at' => 'datetime'];
    }

    /** Whether it waits for its connection's client to be picked: it has none, and its record type belongs to a client. */
    public function needsClient(): bool
    {
        return $this->organization_id === null && in_array(BelongsToOrganization::class, class_uses_recursive(RecordWriters::MODELS[$this->record_type]), true);
    }

    /**
     * Whether a field of an undo holds a value now other than the one its import wrote, as when it was changed by hand
     * after the import.
     */
    public function changedAfterImport(string $field): bool
    {
        $value = $this->values[$field] ?? [];
        if ($this->kind !== 'undo' || ! array_key_exists('applied', $value)) {
            return false;
        }
        $opened = RecordTypes::open($this->record_type, [$field => $value['old']])[$field];
        $applied = RecordTypes::open($this->record_type, [$field => $value['applied']])[$field];

        return ! RecordTypes::same($this->record_type, $field, $opened, $applied);
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /** @return BelongsTo<ApiToken, $this> the company API token that applied or rejected it, when no person did */
    public function resolvedByToken(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'resolved_by_api_token_id');
    }

    /**
     * The status ending its record reads as mid sentence: "let go" for a domain or certificate, else its type's ending
     * status ("Canceled"), or null when the type has none.
     */
    public function endsAs(): ?string
    {
        $record = $this->record();

        return $record instanceof Service && $record->hasStates() ? 'let go' : RecordTypes::ended($this->record_type);
    }

    /**
     * The record it changes, in the same client (or the same company, for a record no client owns, as the client in view
     * sees it), or null for a new one.
     */
    public function record(): ?Model
    {
        if ($this->record_id === null) {
            return null;
        }
        $values = RecordTypes::get($this->record_type)['values'] ?? null;
        if ($values !== null && method_exists($values, 'find')) {
            return $values::find($this->tenant_id, $this->record_id);
        }
        $class = RecordWriters::MODELS[$this->record_type];
        if (! in_array(BelongsToOrganization::class, class_uses_recursive($class), true)) {
            return $class::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->tenant_id)->whereKey($this->record_id)->first();
        }

        return $class::query()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('tenant_id', $this->tenant_id)
            ->where('organization_id', $this->organization_id)->whereKey($this->record_id)->first();
    }
}

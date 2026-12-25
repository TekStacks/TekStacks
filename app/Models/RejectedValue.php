<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationOptional;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;

/**
 * The field values ({field: value}) a source proposed for one record and someone rejected: the record itself, or the
 * source's own id for a new record it proposed. The intake leaves out a field whose value the source sends unchanged,
 * and forgets the field once the source sends a different value. Kept after the rejected update is pruned. One rejected
 * while the update had no client has none.
 */
class RejectedValue extends Model implements OrganizationOptional
{
    use Audited;
    use BelongsToOrganization;

    protected function casts(): array
    {
        return ['values' => 'array'];
    }

    /**
     * What the source had rejected for the record in the current client, or with no client, or null when nothing is
     * remembered or the record cannot be named.
     */
    public static function of(string $source, string $recordType, ?int $recordId, ?string $sourceRecordId, bool $withoutClient = false): ?self
    {
        if ($recordId === null && $sourceRecordId === null) {
            return null;
        }

        return self::query()->when($withoutClient, fn ($q) => $q->withoutGlobalScope(OrganizationScope::class)->whereNull('organization_id'))
            ->where('source', $source)->where('record_type', $recordType)
            ->when($recordId !== null, fn ($q) => $q->where('record_id', $recordId), fn ($q) => $q->whereNull('record_id')->where('source_record_id', $sourceRecordId))
            ->first();
    }

    /** Remembers each new value of a rejected update, in the update's own client, beside what was rejected for its record before. */
    public static function remember(IncomingUpdate $update): void
    {
        if ($update->record_id === null && $update->source_record_id === null) {
            return;
        }
        $memory = self::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $update->organization_id)
            ->where('source', $update->source)->where('record_type', $update->record_type)
            ->when($update->record_id !== null, fn ($q) => $q->where('record_id', $update->record_id), fn ($q) => $q->whereNull('record_id')->where('source_record_id', $update->source_record_id))
            ->first()
            ?? (new self)->forceFill(['tenant_id' => $update->tenant_id, 'organization_id' => $update->organization_id, 'source' => $update->source,
                'record_type' => $update->record_type, 'record_id' => $update->record_id, 'source_record_id' => $update->record_id === null ? $update->source_record_id : null]);
        $memory->forceFill(['values' => [...$memory->values ?? [], ...array_map(fn (array $field) => $field['new'], $update->values)]])->save();
    }
}

<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * A record's link to a source: the source's own id for the record (`external_id`), the connection it came through, if
 * any, and when the source last sent it. A record with a link is matched by it even after a rename. One record can carry
 * links from several sources, and two connections of one source keep their own ids.
 */
class SourceLink extends Model
{
    use Audited;
    use BelongsToOrganization;

    /** @var list<string> */
    protected array $auditExcept = ['last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    /**
     * Links the record to the source under the source's own id for it, through the connection if any, moving an existing
     * link of the connection with that id, and marks it seen now.
     */
    public static function linkRecord(string $source, string $recordType, string $externalId, Model $record, ?int $connectionId = null): self
    {
        $link = self::query()->where('source', $source)->where('source_connection_id', $connectionId)->where('record_type', $recordType)->where('external_id', $externalId)->first() ?? new self;
        $link->forceFill(['source' => $source, 'source_connection_id' => $connectionId, 'record_type' => $recordType, 'external_id' => $externalId,
            'record_id' => $record->getKey(), 'last_seen_at' => now()])->save();

        return $link;
    }
}

<?php

namespace App\Models;

use App\Audit\Audited;
use App\Imports\RecordTypes;
use App\Imports\Sources;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where each field of one record that an applied incoming update wrote came from: `fields` holds, by field, the source's
 * key, the value written and when, in UTC ({field: {source, value, at}}). A later update to the field replaces its entry.
 */
class FieldOrigin extends Model
{
    use Audited;
    use BelongsToOrganization;

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    /**
     * Records that the applied update wrote each of its fields to the record, now, in the update's own client, or the
     * client in view for an update with none.
     */
    public static function written(IncomingUpdate $update, Model $record): void
    {
        // An update with no client, for a record no client owns, keeps the origin in the client in view.
        $organization = $update->organization_id ?? app(Tenancy::class)->organization()->getKey();
        $origin = self::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organization)
            ->where('record_type', $update->record_type)->where('record_id', $record->getKey())->lockForUpdate()->first()
            ?? (new self)->forceFill(['tenant_id' => $update->tenant_id, 'organization_id' => $organization,
                'record_type' => $update->record_type, 'record_id' => $record->getKey()]);
        $at = now()->utc()->toIso8601String();
        $fields = array_map(fn (array $field) => ['source' => $update->source, 'value' => $field['new'], 'at' => $at], $update->values);
        $origin->forceFill(['fields' => [...$origin->fields ?? [], ...$fields]])->save();
    }

    /**
     * Where each field of the record that still holds the value a source wrote came from, as a person reads it ("From
     * Spreadsheet on Dec 23, 2026", the day in the company's zone). A field changed since, by hand or otherwise, has none.
     *
     * @return array<string, string> by field
     */
    public static function of(string $recordType, Model $record): array
    {
        $origin = self::query()->withoutGlobalScope(OrganizationScope::class)->where('record_type', $recordType)->where('record_id', $record->getKey())
            ->when($record->getAttribute('organization_id') !== null, fn ($q) => $q->where('organization_id', $record->getAttribute('organization_id')))
            ->first();
        if ($origin === null) {
            return [];
        }
        $type = RecordTypes::get($recordType);
        $checkboxes = RecordTypes::checkboxes($recordType);
        $sources = app(Sources::class)->all();
        $shown = [];
        foreach ($origin->fields as $field => $from) {
            $now = RecordTypes::current($recordType, $record, $field, $checkboxes);
            $written = RecordTypes::open($recordType, [$field => $from['value']])[$field];
            if ($now === $written || (isset($type['values']) && $type['values']::same($field, $now, $written))) {
                $name = isset($sources[$from['source']]) ? $sources[$from['source']]->name : $from['source'];
                $shown[$field] = "From {$name} on ".Carbon::parse($from['at'])->local()->toFormattedDateString();
            }
        }

        return $shown;
    }
}

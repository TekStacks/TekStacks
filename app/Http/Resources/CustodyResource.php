<?php

namespace App\Http\Resources;

use App\Models\AssetCustody;
use Illuminate\Http\Request;

/**
 * One holding of a piece of equipment, for GET /v1/equipment/{ast}/custody: who had it, where, in what state, with the
 * snapshots taken at the time, the accessories handed out and what came back missing. A holding has no public id of
 * its own; it is only ever listed under its equipment. `started_by` and `ended_by` name who recorded each end.
 *
 * @property AssetCustody $resource
 */
class CustodyResource extends PublicResource
{
    public const OBJECT = 'custody';

    public const WITH = ['statusLabel', 'employee', 'startedBy', 'endedBy'];

    /** The asset snapshot's keys; anything else a future snapshot holds stays out until named here. */
    private const ASSET_SNAPSHOT = ['status', 'status_name', 'condition', 'location', 'room', 'department', 'is_loaner', 'type', 'make', 'model',
        'name', 'serial_number', 'asset_tag', 'specs', 'custom'];

    protected function fields(Request $request): array
    {
        $holding = $this->resource;

        return [
            'status' => $this->stub('statusLabel'),
            'status_role' => $holding->status?->role(),
            'employee' => $this->stub('employee'),
            'employee_snapshot' => $holding->employee_snapshot === null ? null
                : array_intersect_key($holding->employee_snapshot, array_flip(['name', 'email', 'job_title', 'department', 'location'])),
            'location_snapshot' => $holding->location_snapshot === null ? null
                : array_intersect_key($holding->location_snapshot, array_flip(['location', 'room'])),
            'asset_snapshot_start' => $this->snapshot($holding->asset_snapshot_start),
            'asset_snapshot_end' => $this->snapshot($holding->asset_snapshot_end),
            'accessories' => $holding->accessories ?? [],
            'accessories_missing' => $holding->accessories_missing ?? [],
            'is_loan' => $holding->isLoan(),
            'due_back_on' => $this->date($holding->due_back_on),
            'started_at' => $this->time($holding->started_at),
            'ended_at' => $this->time($holding->ended_at),
            'start_note' => $holding->start_note,
            'end_note' => $holding->end_note,
            'started_by' => $this->person('startedBy'),
            'ended_by' => $this->person('endedBy'),
        ];
    }

    /** @param  array<string, mixed>|null  $snapshot  @return array<string, mixed>|null */
    private function snapshot(?array $snapshot): ?array
    {
        return $snapshot === null ? null : array_intersect_key($snapshot, array_flip(self::ASSET_SNAPSHOT));
    }
}

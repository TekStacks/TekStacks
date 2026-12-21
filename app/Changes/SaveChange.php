<?php

namespace App\Changes;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Change;
use App\Models\ChangeFile;
use App\Models\ChangeTarget;
use App\Models\Employee;
use App\Models\File;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way a change is written: its details and the full list of what it touched, together. Approval is checked here
 * so no page can skip it. Each write needs changes.manage and the plan's change log, approving needs changes.approve;
 * $by is the user it is recorded against, or null for an API token, which the activity log names instead. Approving is
 * always a person's act.
 */
class SaveChange
{
    /** The statuses a change may move to from the page, and the ones it may move from. */
    private const MOVES_FROM = ['done' => ['planned'], 'cancelled' => ['planned'], 'rolled_back' => ['done']];

    /**
     * @param  array{title: string, reason: string, ticket_url?: ?string, description?: ?string, rollback?: ?string, status: string, planned_for?: mixed, done_at?: mixed,
     *     requested_by?: ?string, requested_by_text?: ?string, done_by?: ?string, targets?: list<array{kind: string, record?: ?string, label?: ?string}>}  $data
     */
    public function __invoke(?Actor $actor, ?Change $change, array $data, ?User $by): Change
    {
        Authorize::to($actor, 'changes.manage', Feature::ChangeLog);
        $change ??= new Change;
        abort_unless(array_key_exists($data['status'], Change::STATUSES), 422);
        $targets = $this->targets($data['targets'] ?? []);
        $files = $this->files($data['files'] ?? []);

        if ($data['status'] === 'done' && $this->needsApproval() && $change->approved_at === null) {
            throw ValidationException::withMessages(['data.status' => 'This company approves changes before they are done. Ask someone who can approve changes to approve it first.']);
        }

        return DB::transaction(function () use ($change, $data, $by, $targets, $files) {
            $change->fill([
                'title' => trim($data['title']),
                'reason' => trim($data['reason']),
                'ticket_url' => filled($data['ticket_url'] ?? null) ? trim($data['ticket_url']) : null,
                'description' => $data['description'] ?? null,
                'rollback' => $data['rollback'] ?? null,
                'planned_for' => $data['planned_for'] ?? null,
                'done_at' => $data['done_at'] ?? ($data['status'] === 'done' && ! $change->done_at ? now() : $change->done_at),
                'requested_by_text' => filled($data['requested_by_text'] ?? null) ? trim($data['requested_by_text']) : null,
            ]);
            $change->status = $data['status'];
            [$change->requested_by_employee_id, $change->requested_by_user_id] = $this->requester($data['requested_by'] ?? null);
            $change->done_by_user_id = filled($data['done_by'] ?? null) ? User::where('public_id', $data['done_by'])->value('id') : ($change->done_by_user_id ?? $by?->getKey());
            $change->created_by_user_id ??= $by?->getKey();
            $change->save();

            $change->targets()->delete();
            foreach ($targets as $target) {
                $row = new ChangeTarget;
                $row->forceFill(['tenant_id' => $change->tenant_id, 'change_id' => $change->getKey(), ...$target])->save();
            }

            $change->files()->delete();
            foreach ($files as $file) {
                $row = new ChangeFile;
                $row->forceFill(['tenant_id' => $change->tenant_id, 'change_id' => $change->getKey(), ...$file])->save();
            }

            return $change;
        });
    }

    /**
     * @param  list<array{file?: ?string, role?: ?string}>  $rows
     * @return list<array{file_id: int, role: string}>
     */
    private function files(array $rows): array
    {
        $resolved = [];
        foreach (array_values($rows) as $i => $row) {
            $file = filled($row['file'] ?? null) ? File::where('public_id', $row['file'])->first() : null;
            if ($file === null) {
                throw ValidationException::withMessages(["data.files.{$i}.file" => 'Pick a file.']);
            }
            $resolved[$file->getKey()] = ['file_id' => $file->getKey(), 'role' => array_key_exists($row['role'] ?? '', ChangeFile::ROLES) ? $row['role'] : 'other'];
        }

        return array_values($resolved);
    }

    public function approve(?Actor $actor, Change $change, User $by): void
    {
        Authorize::to($actor, 'changes.approve', Feature::ChangeLog);
        abort_unless($change->status === 'planned' && $change->approved_at === null, 422);
        $change->forceFill(['approved_by_user_id' => $by->getKey(), 'approved_at' => now()])->save();
        Audit::record('change', 'approved', $change, ['change' => $change->title]);
    }

    /**
     * Moves a change along: done or canceled only while planned, rolled back only once done. Nothing is ever deleted.
     */
    public function setStatus(?Actor $actor, Change $change, string $status, ?User $by): void
    {
        Authorize::to($actor, 'changes.manage', Feature::ChangeLog);
        abort_unless(array_key_exists($status, Change::STATUSES), 422);
        if (! in_array($change->status, self::MOVES_FROM[$status] ?? [], true)) {
            throw new Conflict(match ($status) {
                'rolled_back' => 'Only a change that is done can be rolled back.',
                'planned' => 'A change is planned when it is recorded, not moved back to planned.',
                default => 'Only a planned change can be marked '.strtolower(Change::STATUSES[$status]).'.',
            });
        }
        if ($status === 'done' && $this->needsApproval() && $change->approved_at === null) {
            throw ValidationException::withMessages(['status' => 'This company approves changes before they are done. Ask someone who can approve changes to approve it first.']);
        }

        $change->status = $status;
        if ($status === 'done') {
            $change->done_at ??= now();
            $change->done_by_user_id ??= $by?->getKey();
        }
        $change->save();
    }

    public function needsApproval(): bool
    {
        return (bool) (app(Tenancy::class)->tenant()->settings['changes_need_approval'] ?? false);
    }

    /** @return array{?int, ?int} The employee or user who asked, from a public id. */
    private function requester(?string $publicId): array
    {
        return match (true) {
            blank($publicId) => [null, null],
            str_starts_with($publicId, Employee::PUBLIC_ID_PREFIX.'_') => [Employee::where('public_id', $publicId)->value('id'), null],
            default => [null, User::where('public_id', $publicId)->value('id')],
        };
    }

    /**
     * @param  list<array{kind: string, record?: ?string, label?: ?string}>  $rows
     * @return list<array<string, mixed>>
     */
    private function targets(array $rows): array
    {
        $resolved = [];
        foreach (array_values($rows) as $i => $row) {
            $kind = (string) ($row['kind'] ?? '');
            if (TargetKinds::isRecord($kind)) {
                $model = TargetKinds::RECORDS[$kind]['model'];
                $record = filled($row['record'] ?? null) ? $model::where('public_id', $row['record'])->first() : null;
                if ($record === null) {
                    throw ValidationException::withMessages(["data.targets.{$i}.record" => 'Pick what it touched.']);
                }
                $resolved[] = ['kind' => $kind, 'subject_type' => $record->getMorphClass(), 'subject_id' => $record->getKey(), 'label' => mb_substr(TargetKinds::name($record), 0, 255)];
            } elseif (isset(TargetKinds::OUTSIDE[$kind])) {
                if (blank($row['label'] ?? null)) {
                    throw ValidationException::withMessages(["data.targets.{$i}.label" => 'Name what it touched, such as the group or share.']);
                }
                $resolved[] = ['kind' => $kind, 'subject_type' => null, 'subject_id' => null, 'label' => mb_substr(trim($row['label']), 0, 255)];
            }
        }

        return $resolved;
    }
}

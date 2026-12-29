<?php

namespace App\Assets;

use App\Auth\Actor;
use App\Models\ApiToken;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\ChecklistItem;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Status;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way an asset changes hands, place or state. Each change closes
 * the open holding with a snapshot of the asset as it ended, and opens a new
 * one with snapshots of the asset, the employee and the location as they are
 * now. An asset always has exactly one open holding until it is disposed.
 *
 * Whoever acts is recorded as the user when it is one; an API token records no user, and its name goes in the note.
 */
class Custody
{
    /** Removes every holding of an asset that is itself being removed, each with its audit entry. */
    public function forget(Asset $asset): void
    {
        AssetCustody::withoutGlobalScope(OrganizationScope::class)->where('asset_id', $asset->getKey())->get()->each->delete();
    }

    /** The first holding, opened when an asset is created. */
    public function open(Asset $asset, ?Actor $by = null, ?string $note = null): AssetCustody
    {
        return $this->openHolding($asset, null, $by, $note);
    }

    /**
     * @param  list<string>  $accessories  handed out with it, checked off at turn in
     * @param  string|null  $dueBackOn  a loan: the day (Y-m-d, company time) it is due back
     * @param  string|null  $assignedOn  the day (Y-m-d, company time) it was assigned; null means now
     */
    public function assign(Asset $asset, Employee $employee, ?Actor $by = null, ?string $note = null, array $accessories = [], ?string $dueBackOn = null, ?string $assignedOn = null): AssetCustody
    {
        Authorize::to($by, 'assets.assign');

        if ((int) $employee->organization_id !== (int) $asset->organization_id) {
            throw ValidationException::withMessages(['employee' => 'Equipment can only be assigned to someone at the same client.']);
        }

        if (! $employee->account_enabled) {
            throw ValidationException::withMessages(['employee' => "{$employee->name} has left; equipment cannot be assigned to them."]);
        }

        return $this->transfer($asset, ['role' => AssetStatus::Assigned], $employee, $by, $note, self::cleanList($accessories), dueBackOn: $dueBackOn, assignedOn: $assignedOn);
    }

    /**
     * Checks it in so it is Available again: nobody holds it. `$returned` is the
     * accessories that came back; anything that went out with it and not in it is
     * recorded as missing. Null means nobody checked, so nothing is flagged.
     *
     * @param  list<string>|null  $returned
     */
    public function checkIn(Asset $asset, ?Actor $by = null, ?string $note = null, ?AssetCondition $condition = null, ?Location $location = null, ?array $returned = null): AssetCustody
    {
        Authorize::to($by, 'assets.assign');
        $holderId = $asset->currentCustody?->employee_id;
        $custody = $this->transfer($asset, array_filter([
            'role' => AssetStatus::InStock,
            'condition' => $condition,
            'location_id' => $location?->getKey(),
        ], fn ($v) => $v !== null), null, $by, $note, returned: $returned);

        if ($holderId) {
            $this->tickCollectSteps($asset, $holderId, $by);
        }

        return $custody;
    }

    /** Back from someone being offboarded: their checklist's step to collect it is done. */
    private function tickCollectSteps(Asset $asset, int $employeeId, ?Actor $by): void
    {
        ChecklistItem::where('asset_id', $asset->getKey())->whereNull('done_at')
            ->whereHas('checklist', fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->open()
                ->where('subject_type', (new Employee)->getMorphClass())->where('subject_id', $employeeId))
            ->with('checklist')->get()
            ->each(function (ChecklistItem $item) use ($by) {
                $item->forceFill(['done_at' => now(), 'done_by_user_id' => self::userId($by)])->save();
                $item->checklist->settle();
            });
    }

    /**
     * A change of status or location by hand, such as sent for repair, lost,
     * or moved. Whoever holds it keeps holding it. `status_id` is one of the
     * tenant's statuses.
     */
    public function move(Asset $asset, array $changes, ?Actor $by = null, ?string $note = null): AssetCustody
    {
        $changes = array_intersect_key($changes, array_flip(['status_id', 'location_id']));

        return $this->transfer($asset, $changes, $asset->currentCustody?->employee, $by, $note);
    }

    /**
     * Moving equipment on its own (the API's move): a new status, a new location or both, with a note. Needs
     * assets.assign. As on the equipment form, only the available status and plain labels are set by hand, and the
     * location is one of the equipment's client's.
     */
    public function relocate(Asset $asset, ?Actor $by, ?Status $status = null, ?Location $location = null, bool $clearLocation = false, ?string $note = null): AssetCustody
    {
        Authorize::to($by, 'assets.assign');
        if ($asset->isDisposed()) {
            throw new Conflict('This equipment is disposed.');
        }
        if ($status !== null && (int) $status->getKey() !== (int) $asset->status_id
            && ($status->archived_at !== null || ! in_array($status->role, [null, 'available'], true))) {
            throw ValidationException::withMessages(['status' => 'Pick one of the listed statuses. Assigning and disposing have their own actions.']);
        }
        if ($location !== null && (int) $location->organization_id !== (int) $asset->organization_id) {
            throw ValidationException::withMessages(['location' => 'Pick one of this client\'s.']);
        }
        if ($status === null && $location === null && ! $clearLocation) {
            throw ValidationException::withMessages(['status' => 'Give a status, a location or both.']);
        }

        $changes = ['location_id' => $location?->getKey() ?? ($clearLocation ? null : $asset->location_id)];
        if ($status !== null) {
            $changes['status_id'] = $status->getKey();
        }

        return $this->move($asset, $changes, $by, $note);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  list<string>  $accessories  handed out with the new holding
     * @param  list<string>|null  $returned  came back from the old one; null when nobody checked
     */
    private function transfer(Asset $asset, array $changes, ?Employee $employee, ?Actor $by, ?string $note, array $accessories = [], ?array $returned = null, ?string $dueBackOn = null, ?string $assignedOn = null): AssetCustody
    {
        if ($asset->isDisposed()) {
            throw new Conflict('This equipment is disposed.');
        }

        return DB::transaction(function () use ($asset, $changes, $employee, $by, $note, $accessories, $returned, $dueBackOn, $assignedOn) {
            // Serialize changes to the same asset: two people assigning it at
            // once must not both see the same open holding.
            Asset::whereKey($asset->getKey())->lockForUpdate()->first();
            $at = $assignedOn !== null ? $this->assignedAt($asset, $assignedOn) : null;

            $this->closeOpenHolding($asset->fresh(), $by, $note, $returned, $at);

            if (isset($changes['role'])) {
                $asset->setStatusRole($changes['role']);
                unset($changes['role']);
            }

            $asset->forceFill($changes)->save();
            $asset->unsetRelation('location');

            return $this->openHolding($asset, $employee, $by, $note, $accessories, $dueBackOn, $at);
        });
    }

    /**
     * When an assignment made on a day (Y-m-d, company time) starts: the start of that day in UTC, or now when
     * the day is today. Never before the last check in or the current holder's holding, so the day of either starts
     * at it.
     *
     * @throws ValidationException when the day is not a date, is in the future, is before the last check in or the
     *                             day the current holder got it, or is not after 1970-01-01 (the earliest the custody
     *                             columns hold in every zone)
     */
    private function assignedAt(Asset $asset, string $day): CarbonInterface
    {
        $zone = app(Tenancy::class)->tenant()->timezone ?: 'UTC';
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if ($parsed === false || $parsed->format('Y-m-d') !== $day) {
            throw ValidationException::withMessages(['assigned_on' => 'Give the day it was assigned as YYYY-MM-DD.']);
        }
        if ($day < '1970-01-02') {
            throw ValidationException::withMessages(['assigned_on' => 'Pick a day after Jan 1, 1970.']);
        }
        if ($day > AssetCustody::today()) {
            throw ValidationException::withMessages(['assigned_on' => 'An assignment cannot start in the future.']);
        }
        $checkedIn = $this->lastCheckIn($asset);
        if ($checkedIn !== null && $day < $checkedIn->local()->toDateString()) {
            throw ValidationException::withMessages(['assigned_on' => 'It was last checked in on '.$checkedIn->local()->toFormattedDateString().'. Pick that day or later.']);
        }
        $held = AssetCustody::where('asset_id', $asset->getKey())->whereNull('ended_at')->whereNotNull('employee_id')->with('employee')->first();
        if ($held !== null && $day < $held->started_at->local()->toDateString()) {
            throw ValidationException::withMessages(['assigned_on' => "{$held->employee->name} has held it since {$held->started_at->local()->toFormattedDateString()}. Pick that day or later."]);
        }
        if ($day === AssetCustody::today()) {
            return now();
        }

        $start = Carbon::parse($day, $zone)->startOfDay()->utc();
        $floor = collect([$checkedIn, $held?->started_at])->filter()->max();

        return $floor !== null && $floor->gt($start) ? $floor->copy()->utc() : $start;
    }

    /**
     * When it was last checked in: the start of the latest holding nobody held that followed one somebody did. Null
     * when it never came back from anyone.
     */
    private function lastCheckIn(Asset $asset): ?CarbonInterface
    {
        $holdings = AssetCustody::where('asset_id', $asset->getKey())->orderByDesc('id')->get(['id', 'employee_id', 'started_at'])->values();

        foreach ($holdings as $i => $holding) {
            $before = $holdings->get($i + 1);
            if ($holding->employee_id === null && $before !== null && $before->employee_id !== null) {
                return $holding->started_at;
            }
        }

        return null;
    }

    /**
     * Ends the current holding. Disposal calls this and opens nothing after.
     *
     * @param  list<string>|null  $returned
     * @param  CarbonInterface|null  $at  when it ended, never before it began; null means now
     */
    public function closeOpenHolding(Asset $asset, ?Actor $by, ?string $note, ?array $returned = null, ?CarbonInterface $at = null): ?AssetCustody
    {
        $open = AssetCustody::where('asset_id', $asset->getKey())->whereNull('ended_at')->first();

        $missing = $open && $returned !== null ? array_values(array_diff($open->accessories ?? [], self::cleanList($returned))) : [];

        $open?->forceFill([
            'accessories_missing' => $missing ?: null,
            'ended_at' => $at && $open ? $at->max($open->started_at) : now(),
            'ended_by_user_id' => self::userId($by),
            'end_note' => self::note($by, $note),
            'asset_snapshot_end' => self::assetSnapshot($asset),
        ])->save();

        return $open;
    }

    /** @param  list<string>  $accessories */
    private function openHolding(Asset $asset, ?Employee $employee, ?Actor $by, ?string $note, array $accessories = [], ?string $dueBackOn = null, ?CarbonInterface $at = null): AssetCustody
    {
        $holding = new AssetCustody([
            'asset_id' => $asset->getKey(),
            'organization_id' => $asset->organization_id,
            'employee_id' => $employee?->getKey(),
            'status' => $asset->status,
            'status_id' => $asset->status_id,
            'employee_snapshot' => $employee ? [...$employee->only(['id', 'name', 'email', 'job_title']), 'department' => $employee->department?->name, 'location' => $employee->location?->name] : null,
            'location_snapshot' => $asset->location_id ? ['id' => $asset->location_id, 'location' => $asset->location?->name, 'room' => $asset->room?->name] : null,
            'asset_snapshot_start' => self::assetSnapshot($asset),
            'started_at' => $at ?? now(),
            'started_by_user_id' => self::userId($by),
            'start_note' => self::note($by, $note),
            'accessories' => $accessories ?: null,
            'due_back_on' => $employee ? $dueBackOn : null,
        ]);
        $holding->save();

        $asset->unsetRelation('currentCustody');

        return $holding;
    }

    /** The user who acted, when it is one; a token or the system records none. */
    public static function userId(?Actor $by): ?int
    {
        return $by instanceof User ? $by->getKey() : null;
    }

    /** The note as given; for an API token, its name first, since no user is recorded. */
    public static function note(?Actor $by, ?string $note): ?string
    {
        if (! $by instanceof ApiToken) {
            return $note;
        }

        return $by->label().(filled($note) ? ': '.$note : '');
    }

    /** @return list<string> */
    private static function cleanList(array $items): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) $i), $items), fn ($i) => $i !== '')));
    }

    /**
     * The equipment as it is now, its oldest MAC address in its specs as `mac_address`.
     *
     * @return array<string, mixed>
     */
    public static function assetSnapshot(Asset $asset): array
    {
        $asset->loadMissing(['type', 'manufacturer', 'location', 'department', 'statusLabel']);

        return [
            'status' => $asset->status?->value,
            'status_name' => $asset->statusLabel?->name,
            'condition' => $asset->condition?->value,
            'location' => $asset->location?->name,
            'room' => $asset->room?->name,
            'department' => $asset->department?->name,
            'is_loaner' => (bool) $asset->is_loaner,
            'type' => $asset->type?->name,
            'make' => $asset->manufacturer?->name,
            'model' => $asset->model,
            'name' => $asset->name,
            'serial_number' => $asset->serial_number,
            'asset_tag' => $asset->asset_tag,
            'specs' => ($mac = $asset->macAddresses()->first()) === null ? $asset->specs : [...$asset->specs ?? [], 'mac_address' => $mac->formatted()],
            'custom' => $asset->custom,
        ];
    }
}

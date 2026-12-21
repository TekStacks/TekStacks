<?php

namespace App\Checklists;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Asset;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Working a checklist: starting one, ticking and unticking steps, recording the drive wipe, adding and removing steps,
 * editing, canceling and reopening. Each needs checklists.manage and the plan's checklists. A canceled checklist
 * changes only by being reopened. Starting one when an employee joins or leaves is the system's own (StartOnChange),
 * straight through Checklist::start.
 */
final class Checklists
{
    public function start(?Actor $actor, ChecklistTemplate $template, Employee|Asset $subject, ?string $dueOn = null, ?int $assigneeId = null): Checklist
    {
        $this->authorize($actor);
        $offered = ChecklistTemplate::offeredFor($subject instanceof Employee ? 'employee' : 'asset', $subject->organization_id)->whereKey($template->getKey())->exists();
        if (! $offered) {
            throw ValidationException::withMessages(['template_id' => 'Pick one of the listed checklists.']);
        }
        $this->validate(null, ['due_on' => $dueOn, 'assigned_to_user_id' => $assigneeId]);

        return DB::transaction(fn () => Checklist::start($template, $subject, $actor, $dueOn, $assigneeId));
    }

    /**
     * Ticks or unticks a step, then the checklist is done or open again to match. A wipe step on equipment is ticked by
     * recordWipe(); unticking it takes the wipe back off equipment not yet disposed.
     */
    public function tick(?Actor $actor, Checklist $checklist, ChecklistItem $step, bool $done = true): void
    {
        $this->working($actor, $checklist, $step);
        $asset = $this->equipment($checklist);

        if ($step->does === 'wipe' && $asset !== null) {
            if ($done && $step->done_at === null) {
                throw new Conflict('Record how the drive was wiped to tick this step.');
            }
            if (! $done && $step->done_at !== null && ! $asset->isDisposed()) {
                $asset->forceFill(['data_sanitized_at' => null, 'data_sanitization_method' => null, 'data_sanitized_by_user_id' => null])->save();
            }
        }

        $this->mark($actor, $checklist, $step, $done);
    }

    /** Ticks the wipe step: when, how, and who (the actor) go on the equipment, ready for disposal. */
    public function recordWipe(?Actor $actor, Checklist $checklist, ChecklistItem $step, string $wipedOn, string $method): Asset
    {
        $this->working($actor, $checklist, $step);
        $asset = $this->equipment($checklist);
        if ($asset === null) {
            throw new Conflict('Only a checklist for equipment records a drive wipe.');
        }
        $zone = app(Tenancy::class)->tenant()->timezone ?: 'UTC';
        Validator::make(['wiped_on' => $wipedOn, 'method' => trim($method)], [
            'wiped_on' => ['required', 'date', 'before_or_equal:'.today($zone)->toDateString()],
            'method' => ['required', 'string', 'max:255'],
        ], [], ['wiped_on' => 'wiped or destroyed on', 'method' => 'how'])->validate();

        DB::transaction(function () use ($actor, $checklist, $step, $asset, $wipedOn, $method, $zone) {
            $asset->forceFill([
                // A picked date is a day in the company's time zone, stored as UTC, as Dispose stores it.
                'data_sanitized_at' => Carbon::parse($wipedOn, $zone)->startOfDay()->utc(),
                'data_sanitization_method' => trim($method),
                'data_sanitized_by_user_id' => $actor instanceof User ? $actor->getKey() : null,
            ])->save();
            $this->mark($actor, $checklist, $step, true);
        });

        return $asset;
    }

    /** A step on this checklist only; the template is left alone. */
    public function addStep(?Actor $actor, Checklist $checklist, string $title, ?string $details = null): ChecklistItem
    {
        $this->working($actor, $checklist);
        $data = ['title' => trim($title), 'details' => filled($details) ? trim($details) : null];
        Validator::make($data, ['title' => ['required', 'string', 'max:255'], 'details' => ['nullable', 'string', 'max:2000']])->validate();

        return DB::transaction(function () use ($checklist, $data) {
            $step = $checklist->items()->create([...$data, 'position' => (int) $checklist->items()->max('position') + 1]);
            $checklist->settle();
            $checklist->unsetRelation('items');

            return $step;
        });
    }

    public function removeStep(?Actor $actor, Checklist $checklist, ChecklistItem $step): void
    {
        $this->working($actor, $checklist, $step);

        DB::transaction(function () use ($checklist, $step) {
            $step->delete();
            $checklist->settle();
            $checklist->unsetRelation('items');
        });
    }

    /** @param  array{name?: string, due_on?: ?string, assigned_to_user_id?: ?int}  $data */
    public function save(?Actor $actor, Checklist $checklist, array $data): Checklist
    {
        $this->working($actor, $checklist);
        $data = Arr::only($data, ['name', 'due_on', 'assigned_to_user_id']);
        if (array_key_exists('name', $data)) {
            $data['name'] = trim((string) $data['name']);
        }
        $this->validate($checklist, $data);

        $checklist->update($data);

        return $checklist;
    }

    /** For one started by mistake or no longer needed. It is kept, and can be reopened. */
    public function cancel(?Actor $actor, Checklist $checklist): void
    {
        $this->working($actor, $checklist);
        if ($checklist->completed_at !== null) {
            throw new Conflict('A finished checklist cannot be canceled.');
        }

        $checklist->forceFill(['cancelled_at' => now()])->save();
    }

    public function reopen(?Actor $actor, Checklist $checklist): void
    {
        $this->authorize($actor);
        if ($checklist->cancelled_at === null) {
            return;
        }

        DB::transaction(function () use ($checklist) {
            $checklist->forceFill(['cancelled_at' => null])->save();
            $checklist->settle();
        });
    }

    private function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'checklists.manage', Feature::Checklists);
    }

    /** The checks before any change to a checklist being worked, and that the step is one of its own. */
    private function working(?Actor $actor, Checklist $checklist, ?ChecklistItem $step = null): void
    {
        $this->authorize($actor);
        if ($step !== null && (int) $step->checklist_id !== (int) $checklist->getKey()) {
            throw new InvalidArgumentException('That step is on another checklist.');
        }
        if ($checklist->cancelled_at !== null) {
            throw new Conflict('This checklist is canceled. Reopen it first.');
        }
    }

    private function mark(?Actor $actor, Checklist $checklist, ChecklistItem $step, bool $done): void
    {
        $step->forceFill($done ? ['done_at' => now(), 'done_by_user_id' => $actor instanceof User ? $actor->getKey() : null] : ['done_at' => null, 'done_by_user_id' => null])->save();
        $checklist->settle();
        $checklist->unsetRelation('items');
    }

    private function equipment(Checklist $checklist): ?Asset
    {
        return $checklist->subject instanceof Asset ? $checklist->subject : null;
    }

    /** @param  array<string, mixed>  $data */
    private function validate(?Checklist $checklist, array $data): void
    {
        Validator::make($data, [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'due_on' => ['nullable', 'date'],
            // Someone current who can work checklists, or whoever it is already for.
            'assigned_to_user_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => $value === null
                || (int) $value === (int) $checklist?->assigned_to_user_id
                || User::whereKey($value)->whereNull('deactivated_at')->first()?->can('checklists.manage')
                || $fail('Pick one of the listed people.')],
        ], [], ['due_on' => 'due', 'assigned_to_user_id' => 'for'])->validate();
    }
}

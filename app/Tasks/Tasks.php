<?php

namespace App\Tasks;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Task;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The team's tasks: add, clone, edit, claim, mark done, reopen and delete. Each needs tasks.manage.
 */
final class Tasks
{
    /**
     * @param  array<string, mixed>  $data  title, notes, due_on, assigned_to_user_id (an integer key in the tenant) and
     *                                      about_asset_id (an integer key of equipment, used when $about is not given)
     */
    public function add(?Actor $actor, array $data, ?Asset $about = null): Task
    {
        return $this->create($actor, $data, $about);
    }

    /**
     * Adds a task in a given client, or in the one being worked in when none is given.
     *
     * @param  array<string, mixed>  $data
     */
    private function create(?Actor $actor, array $data, ?Asset $about, ?int $organizationId = null): Task
    {
        Authorize::to($actor, 'tasks.manage');
        if ($about?->isDisposed()) {
            throw new Conflict('Disposed equipment cannot be changed.');
        }

        $this->validate(null, Arr::only($data, [...(new Task)->getFillable(), 'about_asset_id']));
        $about ??= $this->about($data);
        $data = Arr::only($data, (new Task)->getFillable());

        $task = new Task($data);
        $task->organization_id = $organizationId;
        if ($actor instanceof User) {
            $task->created_by_user_id = $actor->getKey();
        }
        if ($about !== null) {
            $task->subject()->associate($about);
            $task->organization_id = $about->organization_id;
        }
        $task->save();

        return $task;
    }

    /**
     * Adds an open copy of a task in the task's client, titled "<title> - copy", with its notes, due date, assignee and
     * About. An assignee who is no longer active is left off, so the copy is for anyone.
     */
    public function clone(?Actor $actor, Task $task): Task
    {
        $suffix = ' - copy';
        $assignee = $task->assigned_to_user_id !== null && User::whereKey($task->assigned_to_user_id)->whereNull('deactivated_at')->exists()
            ? $task->assigned_to_user_id
            : null;

        $clone = $this->create($actor, [
            'title' => mb_substr($task->title, 0, 255 - mb_strlen($suffix)).$suffix,
            'notes' => $task->notes,
            'due_on' => $task->due_on?->toDateString(),
            'assigned_to_user_id' => $assignee,
        ], $task->subject instanceof Asset ? $task->subject : null, $task->organization_id);

        Audit::record('task', 'cloned', $clone, ['copied from' => $task->title]);

        return $clone;
    }

    /**
     * Sets About when $data has about_asset_id, and clears it when that is null; leaves it as it is otherwise.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?Actor $actor, Task $task, array $data): Task
    {
        Authorize::to($actor, 'tasks.manage');

        $this->validate($task, Arr::only($data, [...$task->getFillable(), 'about_asset_id']));
        $setsAbout = array_key_exists('about_asset_id', $data);
        $about = $this->about($data);
        $data = Arr::only($data, $task->getFillable());

        $task->fill($data);
        if ($setsAbout) {
            $about === null ? $task->subject()->dissociate() : $task->subject()->associate($about);
        }
        $task->save();

        return $task;
    }

    /**
     * Makes a task no one is assigned to the actor's own.
     *
     * The row is locked and read again, so a claim racing another assignment is refused.
     *
     * @throws Conflict when the actor is not a person or the task is already someone's
     */
    public function claim(?Actor $actor, Task $task): void
    {
        Authorize::to($actor, 'tasks.manage');
        if (! $actor instanceof User) {
            throw new Conflict('Only a person can claim a task.');
        }

        DB::transaction(function () use ($actor, $task) {
            $locked = Task::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->assigned_to_user_id !== null) {
                throw new Conflict('This task is already assigned to someone.');
            }

            $locked->forceFill(['assigned_to_user_id' => $actor->getKey()])->save();
            $task->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function complete(?Actor $actor, Task $task): void
    {
        Authorize::to($actor, 'tasks.manage');

        if ($task->completed_at === null) {
            $task->forceFill(['completed_at' => now(), 'completed_by_user_id' => $actor instanceof User ? $actor->getKey() : null])->save();
        }
    }

    public function reopen(?Actor $actor, Task $task): void
    {
        Authorize::to($actor, 'tasks.manage');

        $task->forceFill(['completed_at' => null, 'completed_by_user_id' => null])->save();
    }

    public function delete(?Actor $actor, Task $task): void
    {
        Authorize::to($actor, 'tasks.manage');

        $task->delete();
    }

    /**
     * The equipment a form picked for About.
     *
     * @param  array<string, mixed>  $data
     */
    private function about(array $data): ?Asset
    {
        $key = $data['about_asset_id'] ?? null;

        return $key === null ? null : Asset::withoutGlobalScope(OrganizationScope::class)->find($key);
    }

    /** @param  array<string, mixed>  $data */
    private function validate(?Task $task, array $data): void
    {
        Validator::make($data, [
            'title' => [...($task === null ? [] : ['sometimes']), 'required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:65535'],
            'due_on' => ['nullable', 'date'],
            // Someone current, or whoever the task is already for.
            'assigned_to_user_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => $value === null
                || (int) $value === (int) $task?->assigned_to_user_id
                || User::whereKey($value)->whereNull('deactivated_at')->exists()
                || $fail('Pick one of the listed people.')],
            // Equipment of the task's client that is not disposed, or what the task is already about.
            'about_asset_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => $value === null
                || ($task?->subject_type === (new Asset)->getMorphClass() && (int) $value === (int) $task->subject_id)
                || Asset::withoutGlobalScope(OrganizationScope::class)->active()->whereKey($value)
                    ->where('organization_id', $task?->organization_id ?? app(Tenancy::class)->organization()->getKey())->exists()
                || $fail('Pick one of the listed equipment.')],
        ], [], ['due_on' => 'due', 'assigned_to_user_id' => 'for', 'about_asset_id' => 'about'])->validate();
    }
}

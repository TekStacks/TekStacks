<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\TaskResource;
use App\Models\Asset;
use App\Models\Task;
use App\Support\PublicIds;
use App\Tasks\Tasks;
use App\Writes\Conflict;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Tasks: the team's to do list, optionally about a piece of equipment, through Tasks
 * with the token as the actor. A task made by a token is unassigned: users are not in the API. tasks.manage reads and
 * writes, as in the app.
 *
 * @group Tasks
 * The team's to do list, optionally about a piece of equipment. A task made with a token is unassigned.
 */
class TaskController extends ApiController
{
    /**
     * List tasks
     *
     * Needs `tasks.manage`.
     *
     * @queryParam state string open by default, done, or all. Example: open
     * @queryParam subject string Equipment's id. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\TaskResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['state' => ['sometimes', Rule::in(['open', 'done', 'all'])], 'subject' => ['sometimes', 'string']]);
        $query = Task::query();
        match ($request->query('state', 'open')) {
            'done' => $query->whereNotNull('completed_at'),
            'all' => null,
            default => $query->open(),
        };
        if ($request->filled('subject')) {
            $query->where('subject_type', (new Asset)->getMorphClass())->where('subject_id', PublicIds::key(Asset::class, $request->query('subject')) ?? 0);
        }

        return $this->list($request, $query, TaskResource::class);
    }

    /**
     * Get a task
     *
     * Needs `tasks.manage`.
     *
     * @apiResource App\Http\Resources\TaskResource
     */
    public function show(Request $request, string $task): JsonResponse
    {
        return $this->one($request, $this->find(Task::class, $task), TaskResource::class);
    }

    /**
     * Add a task
     *
     * About equipment, it is in the equipment's client. Needs `tasks.manage`.
     *
     * @bodyParam title string required Example: Replace the UPS battery
     * @bodyParam notes string No-example
     * @bodyParam due_on string YYYY-MM-DD. Example: 2026-11-15
     * @bodyParam subject string Equipment's id. Example: :asset
     * @bodyParam client string The client, for a token for all clients and no subject. No-example
     *
     * @apiResource 201 App\Http\Resources\TaskResource
     */
    public function store(Request $request, Tasks $tasks): JsonResponse
    {
        $body = $this->body($request, ['title', 'notes', 'due_on', 'subject']);
        $this->shape($body);
        $subject = $this->resolve(Asset::class, $body['subject'] ?? null, 'subject');
        $subject === null ? $this->requireClient() : $this->workIn($subject);
        $task = $tasks->add($this->token($request), array_intersect_key($body, array_flip(['title', 'notes', 'due_on'])), $subject);

        return $this->one($request, $task->fresh(), TaskResource::class, status: 201);
    }

    /**
     * Edit a task
     *
     * Needs `tasks.manage`.
     *
     * @bodyParam title string No-example
     * @bodyParam notes string No-example
     * @bodyParam due_on string YYYY-MM-DD. No-example
     *
     * @apiResource App\Http\Resources\TaskResource
     */
    public function update(Request $request, string $task, Tasks $tasks): JsonResponse
    {
        $task = $this->find(Task::class, $task);
        $this->workIn($task);
        $body = $this->body($request, ['title', 'notes', 'due_on']);
        $this->shape($body);
        $tasks->save($this->token($request), $task, $body);

        return $this->one($request, $task->fresh(), TaskResource::class);
    }

    /**
     * Mark as done
     *
     * A done task is a 409. Needs `tasks.manage`.
     *
     * @apiResource App\Http\Resources\TaskResource
     */
    public function complete(Request $request, string $task, Tasks $tasks): JsonResponse
    {
        $task = $this->find(Task::class, $task);
        $this->workIn($task);
        $this->body($request, []);
        if ($task->completed_at !== null) {
            throw new Conflict('This task is already done.');
        }
        $tasks->complete($this->token($request), $task);

        return $this->one($request, $task->fresh(), TaskResource::class);
    }

    /**
     * Reopen a task
     *
     * Only a done one. Needs `tasks.manage`.
     *
     * @apiResource App\Http\Resources\TaskResource
     */
    public function reopen(Request $request, string $task, Tasks $tasks): JsonResponse
    {
        $task = $this->find(Task::class, $task);
        $this->workIn($task);
        $this->body($request, []);
        if ($task->completed_at === null) {
            throw new Conflict('This task is not done.');
        }
        $tasks->reopen($this->token($request), $task);

        return $this->one($request, $task->fresh(), TaskResource::class);
    }

    /** @param  array<string, mixed>  $body */
    private function shape(array $body): void
    {
        Validator::make($body, ['title' => ['sometimes', 'string'], 'notes' => ['nullable', 'string'], 'due_on' => ['nullable', 'date_format:Y-m-d'], 'subject' => ['nullable', 'string']])->validate();
    }
}

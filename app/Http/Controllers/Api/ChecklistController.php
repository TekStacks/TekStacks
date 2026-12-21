<?php

namespace App\Http\Controllers\Api;

use App\Checklists\Checklists;
use App\Http\Resources\ChecklistResource;
use App\Models\Asset;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Writes\Conflict;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checklists: onboarding, offboarding and equipment checklists with their steps,
 * starting one, ticking and unticking steps (a wipe step with when and how), adding a step, editing, canceling and
 * reopening, through Checklists with the token as the actor. Nobody is assigned: users are not in the API.
 *
 * @group People and access
 *
 * @subgroup Checklists
 *
 * @subgroupDescription Onboarding, offboarding and equipment checklists and their steps. Nobody is assigned through the API.
 */
class ChecklistController extends ApiController
{
    /**
     * List checklists
     *
     * With their steps. Needs `checklists.view` and the plan's Checklists.
     *
     * @queryParam state string open by default, done, cancelled, or all. Example: open
     * @queryParam subject string An employee's or equipment's id. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\ChecklistResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['state' => ['sometimes', Rule::in(['open', 'done', 'cancelled', 'all'])], 'subject' => ['sometimes', 'string']]);
        $query = Checklist::query();
        if (($state = $request->query('state', 'open')) !== 'all') {
            $query->inState($state);
        }
        if ($request->filled('subject')) {
            $subject = $this->subject($request->query('subject'), 'subject', fail: false);
            $subject === null ? $query->whereRaw('1 = 0') : $query->whereMorphedTo('subject', $subject);
        }

        return $this->list($request, $query, ChecklistResource::class);
    }

    /**
     * Get a checklist
     *
     * Needs `checklists.view` and the plan's Checklists.
     *
     * @apiResource App\Http\Resources\ChecklistResource
     */
    public function show(Request $request, string $checklist): JsonResponse
    {
        return $this->one($request, $this->find(Checklist::class, $checklist), ChecklistResource::class);
    }

    /**
     * Start a checklist
     *
     * From a template offered for the subject, in the subject's client. Needs `checklists.manage` and the plan's
     * Checklists.
     *
     * @bodyParam template string required A checklist template's id. Example: :template
     * @bodyParam subject string required An employee's or equipment's id. Example: :employee
     * @bodyParam due_on string YYYY-MM-DD. No-example
     *
     * @apiResource 201 App\Http\Resources\ChecklistResource
     */
    public function store(Request $request, Checklists $checklists): JsonResponse
    {
        $body = $this->body($request, ['template', 'subject', 'due_on']);
        Validator::make($body, ['template' => ['required', 'string'], 'subject' => ['required', 'string'], 'due_on' => ['nullable', 'date_format:Y-m-d']])->validate();
        $subject = $this->subject($body['subject'], 'subject');
        $this->workIn($subject);
        $template = $this->resolve(ChecklistTemplate::query(), $body['template'], 'template');

        $checklist = $this->named(['template_id' => 'template'], fn () => $checklists->start($this->token($request), $template, $subject, $body['due_on'] ?? null));

        return $this->one($request, $checklist->fresh(), ChecklistResource::class, status: 201);
    }

    /**
     * Edit a checklist
     *
     * Needs `checklists.manage` and the plan's Checklists.
     *
     * @bodyParam name string No-example
     * @bodyParam due_on string YYYY-MM-DD. Example: 2026-11-02
     *
     * @apiResource App\Http\Resources\ChecklistResource
     */
    public function update(Request $request, string $checklist, Checklists $checklists): JsonResponse
    {
        $checklist = $this->find(Checklist::class, $checklist);
        $this->workIn($checklist);
        $body = $this->body($request, ['name', 'due_on']);
        Validator::make($body, ['name' => ['sometimes', 'required', 'string'], 'due_on' => ['nullable', 'date_format:Y-m-d']])->validate();
        $checklists->save($this->token($request), $checklist, $body);

        return $this->one($request, $checklist->fresh(), ChecklistResource::class);
    }

    /**
     * Tick a step
     *
     * A wipe step on an equipment checklist takes wiped_on and method, which go on the equipment. A dispose step is
     * ticked only by disposing the equipment (409). A ticked step is a 409. Needs `checklists.manage` and the plan's
     * Checklists.
     *
     * @bodyParam wiped_on string YYYY-MM-DD, for a wipe step. No-example
     * @bodyParam method string How it was wiped, for a wipe step. No-example
     *
     * @apiResource App\Http\Resources\ChecklistResource
     */
    public function tick(Request $request, string $checklist, string $step, Checklists $checklists): JsonResponse
    {
        [$checklist, $step] = $this->stepOf($checklist, $step);
        $this->workIn($checklist);
        $body = $this->body($request, ['wiped_on', 'method']);
        $equipment = $checklist->subject instanceof Asset;
        if ($step->done_at !== null) {
            throw new Conflict('This step is already ticked.');
        }

        if ($step->does === 'wipe' && $equipment) {
            Validator::make($body, ['wiped_on' => ['required', 'date_format:Y-m-d'], 'method' => ['required', 'string']], [], ['wiped_on' => 'wiped on'])->validate();
            $checklists->recordWipe($this->token($request), $checklist, $step, $body['wiped_on'], $body['method']);
        } else {
            if ($body !== []) {
                throw ValidationException::withMessages(collect($body)->keys()->mapWithKeys(fn ($field) => [$field => ['Only a wipe step takes this field.']])->all());
            }
            if ($step->does === 'dispose' && $equipment) {
                throw new Conflict('This step is ticked by disposing the equipment.');
            }
            $checklists->tick($this->token($request), $checklist, $step);
        }

        return $this->one($request, $checklist->fresh(), ChecklistResource::class);
    }

    /**
     * Untick a step
     *
     * Unticking a wipe step takes the wipe back off equipment not yet disposed. Needs `checklists.manage` and the
     * plan's Checklists.
     *
     * @apiResource App\Http\Resources\ChecklistResource
     */
    public function untick(Request $request, string $checklist, string $step, Checklists $checklists): JsonResponse
    {
        [$checklist, $step] = $this->stepOf($checklist, $step);
        $this->workIn($checklist);
        $this->body($request, []);
        if ($step->done_at === null) {
            throw new Conflict('This step is not ticked.');
        }
        $checklists->tick($this->token($request), $checklist, $step, false);

        return $this->one($request, $checklist->fresh(), ChecklistResource::class);
    }

    /**
     * Add a step
     *
     * On this checklist only, after the others. Needs `checklists.manage` and the plan's Checklists.
     *
     * @bodyParam title string required Example: Order a headset
     * @bodyParam details string No-example
     *
     * @apiResource 201 App\Http\Resources\ChecklistResource
     */
    public function addStep(Request $request, string $checklist, Checklists $checklists): JsonResponse
    {
        $checklist = $this->find(Checklist::class, $checklist);
        $this->workIn($checklist);
        $body = $this->body($request, ['title', 'details']);
        Validator::make($body, ['title' => ['required', 'string'], 'details' => ['nullable', 'string']])->validate();
        $checklists->addStep($this->token($request), $checklist, $body['title'], $body['details'] ?? null);

        return $this->one($request, $checklist->fresh(), ChecklistResource::class, status: 201);
    }

    /**
     * Cancel a checklist
     *
     * Kept, and can be reopened. A finished checklist is a 409. Needs `checklists.manage` and the plan's Checklists.
     *
     * @apiResource App\Http\Resources\ChecklistResource
     */
    public function cancel(Request $request, string $checklist, Checklists $checklists): JsonResponse
    {
        $checklist = $this->find(Checklist::class, $checklist);
        $this->workIn($checklist);
        $this->body($request, []);
        if ($checklist->cancelled_at !== null) {
            throw new Conflict('This checklist is already canceled.');
        }
        $checklists->cancel($this->token($request), $checklist);

        return $this->one($request, $checklist->fresh(), ChecklistResource::class);
    }

    /**
     * Reopen a checklist
     *
     * Only a canceled one. Needs `checklists.manage` and the plan's Checklists.
     *
     * @apiResource App\Http\Resources\ChecklistResource
     */
    public function reopen(Request $request, string $checklist, Checklists $checklists): JsonResponse
    {
        $checklist = $this->find(Checklist::class, $checklist);
        $this->workIn($checklist);
        $this->body($request, []);
        if ($checklist->cancelled_at === null) {
            throw new Conflict('Only a canceled checklist is reopened.');
        }
        $checklists->reopen($this->token($request), $checklist);

        return $this->one($request, $checklist->fresh(), ChecklistResource::class);
    }

    /** @return array{0: Checklist, 1: ChecklistItem} */
    private function stepOf(string $checklist, string $step): array
    {
        $checklist = $this->find(Checklist::class, $checklist);

        return [$checklist, $this->find(ChecklistItem::query()->where('checklist_id', $checklist->getKey()), $step)];
    }

    /** An employee (`emp_...`) or a piece of equipment (`ast_...`) by public id, as the token sees it. */
    private function subject(mixed $publicId, string $field, bool $fail = true): Employee|Asset|null
    {
        $model = match (true) {
            is_string($publicId) && str_starts_with($publicId, Employee::PUBLIC_ID_PREFIX.'_') => Employee::class,
            is_string($publicId) && str_starts_with($publicId, Asset::PUBLIC_ID_PREFIX.'_') => Asset::class,
            default => null,
        };
        $found = $model === null ? null : $model::where('public_id', $publicId)->first();
        if ($found === null && $fail) {
            throw ValidationException::withMessages([$field => ["The selected {$field} is invalid: name an employee (emp_...) or equipment (ast_...)."]]);
        }

        return $found;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Changes\SaveChange;
use App\Changes\TargetKinds;
use App\Features\Feature;
use App\Http\Resources\ChangeResource;
use App\Models\Change;
use App\Models\ChangeFile;
use App\Models\ChangeTarget;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The change log: recording a change with what it touched and its files, editing it,
 * and moving it along (done or canceled from planned, rolled back from done), through SaveChange with the token as
 * the actor. Approving is never offered to a company token; when the company approves changes, done waits
 * for a person to approve it in the app.
 *
 * @group Documentation
 *
 * @subgroup Change management
 *
 * @subgroupDescription The change log: what changed, why, what it touched and its files, moved from planned to done, canceled or rolled back. Approving a change is never done with a company token.
 */
class ChangeController extends ApiController
{
    private const FIELDS = ['title', 'reason', 'ticket_url', 'description', 'rollback', 'planned_for', 'requested_by', 'targets', 'files'];

    /**
     * List changes
     *
     * Needs `changes.view` and the plan's Change management.
     *
     * @queryParam status string planned, done, rolled_back or cancelled. No-example
     * @queryParam touched string A target kind. No-example
     * @queryParam search string No-example
     * @queryParam include string Any of targets, files. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\ChangeResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'status' => ['sometimes', Rule::in(array_keys(Change::STATUSES))],
            'touched' => ['sometimes', Rule::in([...array_keys(TargetKinds::RECORDS), ...array_keys(TargetKinds::OUTSIDE)])],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = Change::query()->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->filled('touched'), fn (Builder $q) => $q->whereHas('targets', fn (Builder $t) => $t->where('kind', $request->query('touched'))));
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('reason', 'like', $like)->orWhere('description', 'like', $like));
        }

        return $this->changes($request, $query);
    }

    /**
     * Get a change
     *
     * Needs `changes.view` and the plan's Change management.
     *
     * @queryParam include string Any of targets, files. No-example
     *
     * @apiResource App\Http\Resources\ChangeResource
     */
    public function show(Request $request, string $change): JsonResponse
    {
        return $this->change($request, $this->find(Change::class, $change));
    }

    /**
     * Record a change
     *
     * It is recorded as planned. A target names only a kind the token can see. Needs `changes.manage` and the plan's
     * Change management.
     *
     * @bodyParam title string required Example: Open RDP for the vendor
     * @bodyParam reason string required Example: Remote support for the phone system
     * @bodyParam ticket_url string No-example
     * @bodyParam description string No-example
     * @bodyParam rollback string How to undo it. No-example
     * @bodyParam planned_for string ISO 8601. Example: 2026-10-20T22:00:00Z
     * @bodyParam requested_by string An employee's id, or any text. Example: :employee
     * @bodyParam targets object[] What it touched: a record's kind and id, or an outside kind and a label.
     * @bodyParam targets[].kind string required equipment, employee, location, doc_page, file, circuit, service, subnet; or account, group, acl, share, firewall, dns, other. Example: equipment
     * @bodyParam targets[].record string A record's id, for a record kind. Example: :asset
     * @bodyParam targets[].label string For an outside kind. No-example
     * @bodyParam files object[] Files with their role; needs files.view. No-example
     * @bodyParam files[].file string required No-example
     * @bodyParam files[].role string before, after or other. No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\ChangeResource
     */
    public function store(Request $request, SaveChange $save): JsonResponse
    {
        $body = $this->body($request, self::FIELDS);
        $this->shape($request, $body, creating: true);
        $this->requireClient();

        $change = $this->unwrapped(fn () => $save($this->token($request), null, [...$this->data($body), 'status' => 'planned'], $this->person($request)));

        return $this->change($request, $change->fresh(), 201);
    }

    /**
     * Edit a change
     *
     * Only the fields sent change; targets and files sent replace the lists there were. Needs `changes.manage` and the
     * plan's Change management.
     *
     * @bodyParam title string No-example
     * @bodyParam reason string No-example
     * @bodyParam ticket_url string No-example
     * @bodyParam description string No-example
     * @bodyParam rollback string How to undo it. No-example
     * @bodyParam planned_for string ISO 8601. Example: 2026-10-20T22:00:00Z
     * @bodyParam requested_by string An employee's id, or any text. Example: :employee
     * @bodyParam targets object[] What it touched: a record's kind and id, or an outside kind and a label.
     * @bodyParam targets[].kind string required equipment, employee, location, doc_page, file, circuit, service, subnet; or account, group, acl, share, firewall, dns, other. Example: equipment
     * @bodyParam targets[].record string A record's id, for a record kind. Example: :asset
     * @bodyParam targets[].label string For an outside kind. No-example
     * @bodyParam files object[] Files with their role; needs files.view. No-example
     * @bodyParam files[].file string required No-example
     * @bodyParam files[].role string before, after or other. No-example
     *
     * @apiResource App\Http\Resources\ChangeResource
     */
    public function update(Request $request, string $change, SaveChange $save): JsonResponse
    {
        $change = $this->find(Change::class, $change);
        $this->workIn($change);
        $body = $this->body($request, self::FIELDS);
        $this->shape($request, $body, creating: false);

        $this->unwrapped(fn () => $save($this->token($request), $change, [...$this->current($change), ...$this->data($body), 'status' => $change->status, 'done_at' => $change->done_at], $this->person($request)));

        return $this->change($request, $change->fresh());
    }

    /**
     * Mark as done
     *
     * From planned. When the company approves changes, only once a person approved it in TekStacks (422 on status
     * until then). Needs `changes.manage` and the plan's Change management.
     *
     * @apiResource App\Http\Resources\ChangeResource
     */
    public function done(Request $request, string $change, SaveChange $save): JsonResponse
    {
        return $this->move($request, $change, $save, 'done');
    }

    /**
     * Mark as rolled back
     *
     * From done. Needs `changes.manage` and the plan's Change management.
     *
     * @apiResource App\Http\Resources\ChangeResource
     */
    public function rolledBack(Request $request, string $change, SaveChange $save): JsonResponse
    {
        return $this->move($request, $change, $save, 'rolled_back');
    }

    /**
     * Cancel a change
     *
     * From planned. Needs `changes.manage` and the plan's Change management.
     *
     * @apiResource App\Http\Resources\ChangeResource
     */
    public function cancel(Request $request, string $change, SaveChange $save): JsonResponse
    {
        return $this->move($request, $change, $save, 'cancelled');
    }

    private function move(Request $request, string $change, SaveChange $save, string $status): JsonResponse
    {
        $change = $this->find(Change::class, $change);
        $this->workIn($change);
        $this->body($request, []);
        $save->setStatus($this->token($request), $change, $status, $this->person($request));

        return $this->change($request, $change->fresh());
    }

    private function changes(Request $request, Builder $query): JsonResponse
    {
        return $this->list($request, $query, ChangeResource::class, ['targets', 'files']);
    }

    private function change(Request $request, Change $change, int $status = 200): JsonResponse
    {
        return $this->one($request, $change, ChangeResource::class, ['targets', 'files'], $status);
    }

    /**
     * The change as SaveChange keeps it, for an edit that sends only some fields. Who asked stays as it was, a user
     * included, without the API ever naming the user.
     *
     * @return array<string, mixed>
     */
    private function current(Change $change): array
    {
        $requester = match (true) {
            $change->requested_by_employee_id !== null => Employee::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereKey($change->requested_by_employee_id)->value('public_id'),
            $change->requested_by_user_id !== null => User::whereKey($change->requested_by_user_id)->value('public_id'),
            default => null,
        };

        return [
            'title' => $change->title, 'reason' => $change->reason, 'ticket_url' => $change->ticket_url, 'description' => $change->description,
            'rollback' => $change->rollback, 'planned_for' => $change->planned_for, 'requested_by' => $requester, 'requested_by_text' => $change->requested_by_text,
            'targets' => ChangeTarget::where('change_id', $change->getKey())->with('subject')->get()
                ->map(fn (ChangeTarget $t) => ['kind' => $t->kind, 'record' => $t->subject?->getAttribute('public_id'), 'label' => $t->label])->all(),
            'files' => ChangeFile::where('change_id', $change->getKey())->with('file')->get()
                ->map(fn (ChangeFile $f) => ['file' => $f->file?->public_id, 'role' => $f->role])->filter(fn (array $f) => $f['file'] !== null)->values()->all(),
        ];
    }

    /**
     * The body under SaveChange's names: planned_for as UTC, requested_by split into an employee or text.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function data(array $body): array
    {
        $data = array_intersect_key($body, array_flip(['title', 'reason', 'ticket_url', 'description', 'rollback', 'targets', 'files']));
        if (array_key_exists('planned_for', $body)) {
            $data['planned_for'] = $body['planned_for'] === null ? null : Carbon::parse($body['planned_for'])->utc();
        }
        if (array_key_exists('requested_by', $body)) {
            $employee = is_string($body['requested_by']) && str_starts_with($body['requested_by'], Employee::PUBLIC_ID_PREFIX.'_');
            $data['requested_by'] = $employee ? $this->resolve(Employee::class, $body['requested_by'], 'requested_by')->public_id : null;
            $data['requested_by_text'] = $employee ? null : $body['requested_by'];
        }

        return $data;
    }

    /**
     * Each field's type, and what the token may name: a target only of a kind it can see, a file only with files.view.
     *
     * @param  array<string, mixed>  $body
     */
    private function shape(Request $request, array $body, bool $creating): void
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $kinds = [...array_keys(TargetKinds::RECORDS), ...array_keys(TargetKinds::OUTSIDE)];
        Validator::make($body, [
            'title' => [...$required, 'string', 'max:255'],
            'reason' => [...$required, 'string', 'max:2000'],
            'ticket_url' => ['nullable', 'url', 'max:255'],
            'description' => ['nullable', 'string', 'max:65535'],
            'rollback' => ['nullable', 'string', 'max:65535'],
            'planned_for' => ['nullable', 'date'],
            'requested_by' => ['nullable', 'string', 'max:255'],
            'targets' => ['sometimes', 'array', 'max:100'],
            'targets.*' => ['array:kind,record,label'],
            'targets.*.kind' => ['required', Rule::in($kinds)],
            'targets.*.record' => ['nullable', 'string'],
            'targets.*.label' => ['nullable', 'string', 'max:255'],
            'files' => ['sometimes', 'array', 'max:50'],
            'files.*' => ['array:file,role'],
            'files.*.file' => ['required', 'string'],
            'files.*.role' => ['nullable', Rule::in(array_keys(ChangeFile::ROLES))],
        ])->validate();

        $token = $this->token($request);
        $tenant = app(Tenancy::class)->tenant();
        $refused = [];
        foreach (array_values($body['targets'] ?? []) as $i => $target) {
            $record = TargetKinds::RECORDS[$target['kind']] ?? null;
            if ($record !== null && (! $token->can($record['can']) || (isset($record['feature']) && ! $tenant->hasFeature($record['feature'])))) {
                $refused["targets.{$i}.kind"] = [($token instanceof User ? 'You cannot name ' : 'This token cannot name ').strtolower($record['label']).' records: it needs '.$record['can'].'.'];
            }
        }
        if (($body['files'] ?? []) !== [] && (! $token->can('files.view') || ! $tenant->hasFeature(Feature::Files))) {
            $refused['files'] = [($token instanceof User ? 'You cannot' : 'This token cannot').' attach files: it needs files.view.'];
        }
        if ($refused !== []) {
            throw ValidationException::withMessages($refused);
        }
    }

    /**
     * SaveChange's errors come back under data.*, the form's names; the API's have no prefix.
     *
     * @template T
     *
     * @param  \Closure(): T  $write
     * @return T
     */
    private function unwrapped(\Closure $write): mixed
    {
        try {
            return $write();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => [preg_replace('/^data\./', '', $key) => $messages])->all());
        }
    }
}

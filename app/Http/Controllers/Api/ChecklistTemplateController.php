<?php

namespace App\Http\Controllers\Api;

use App\Checklists\ChecklistTemplates;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\ChecklistTemplateResource;
use App\Models\ApiToken;
use App\Models\ChecklistTemplate;
use App\Models\Organization;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Checklist templates: add, edit and archive or unarchive, through ChecklistTemplates as
 * the Configure page does. Each needs checklists.templates and the plan's Checklists. A template's steps are copied into
 * a checklist when it starts, so editing a template never changes a checklist already started.
 *
 * @group People and access
 *
 * @subgroup Checklists
 */
class ChecklistTemplateController extends ApiController
{
    private const FIELDS = ['name' => 'name', 'description' => 'description', 'applies_to' => 'applies_to', 'collects_equipment' => 'collect_equipment', 'steps' => 'steps'];

    /**
     * Add a checklist template
     *
     * Needs `checklists.templates` and the plan's Checklists. A token for one client cannot: templates are the
     * company's.
     *
     * @bodyParam name string required Example: Branch opening
     * @bodyParam applies_to string employee (the default) or asset. Example: employee
     * @bodyParam description string No-example
     * @bodyParam collects_equipment boolean For an employee template: list their equipment to collect. Example: false
     * @bodyParam for_client string Only for this client, a client's id; every client without it. No-example
     * @bodyParam steps object[] required The steps, in order: each a title, details (how, or where) and, for equipment, does (wipe or dispose).
     * @bodyParam steps[].title string required Example: Order the circuit
     * @bodyParam steps[].details string No-example
     * @bodyParam steps[].does string wipe or dispose, for an equipment template. No-example
     *
     * @apiResource 201 App\Http\Resources\ChecklistTemplateResource
     */
    public function store(Request $request, ChecklistTemplates $templates): JsonResponse
    {
        $this->companyWide($request);
        $template = $this->named(self::names(), fn () => $templates->save($this->token($request), null, $this->data($request)));

        return $this->one($request, $template->fresh(), ChecklistTemplateResource::class, status: 201);
    }

    /**
     * Edit a checklist template
     *
     * Only the fields sent change. `steps`, when sent, is the whole ordered list and replaces the old one: read the
     * template, change its steps, and send them all back. Checklists already started keep their own steps. Needs
     * `checklists.templates` and the plan's Checklists.
     *
     * @bodyParam name string No-example
     * @bodyParam applies_to string employee or asset. No-example
     * @bodyParam description string No-example
     * @bodyParam collects_equipment boolean No-example
     * @bodyParam for_client string A client's id, or null for every client. No-example
     * @bodyParam steps object[] The whole list of steps, in order. No-example
     * @bodyParam steps[].title string required Example: Order the circuit
     * @bodyParam steps[].details string No-example
     * @bodyParam steps[].does string wipe or dispose, for an equipment template. No-example
     *
     * @apiResource App\Http\Resources\ChecklistTemplateResource
     */
    public function update(Request $request, string $template, ChecklistTemplates $templates): JsonResponse
    {
        $this->companyWide($request);
        $template = $this->find(ChecklistTemplate::class, $template);
        $this->named(self::names(), fn () => $templates->save($this->token($request), $template, $this->data($request)));

        return $this->one($request, $template->fresh(), ChecklistTemplateResource::class);
    }

    /**
     * Archive a checklist template
     *
     * It stops being offered; checklists started from it are kept. Needs `checklists.templates` and the plan's
     * Checklists.
     *
     * @apiResource App\Http\Resources\ChecklistTemplateResource
     */
    public function archive(Request $request, string $template, ChecklistTemplates $templates): JsonResponse
    {
        return $this->setArchived($request, $template, $templates, true);
    }

    /**
     * Unarchive a checklist template
     *
     * Needs `checklists.templates` and the plan's Checklists.
     *
     * @apiResource App\Http\Resources\ChecklistTemplateResource
     */
    public function unarchive(Request $request, string $template, ChecklistTemplates $templates): JsonResponse
    {
        return $this->setArchived($request, $template, $templates, false);
    }

    private function setArchived(Request $request, string $template, ChecklistTemplates $templates, bool $archived): JsonResponse
    {
        $this->companyWide($request);
        $template = $this->find(ChecklistTemplate::class, $template);
        $this->body($request, []);
        $templates->archive($this->token($request), $template, $archived);

        return $this->one($request, $template->fresh(), ChecklistTemplateResource::class);
    }

    /** Templates are the company's, so a token for one client cannot change them, as with the other shared lists. */
    private function companyWide(Request $request): void
    {
        $actor = $this->token($request);
        if ($actor instanceof ApiToken && $actor->organization_id !== null) {
            throw new HttpResponseException(AuthenticateApiToken::error(403, 'A token for one client cannot change the company\'s checklist templates.'));
        }
    }

    /** @return array<string, mixed> the body as ChecklistTemplates takes it */
    private function data(Request $request): array
    {
        $body = $this->body($request, [...array_keys(self::FIELDS), 'for_client']);
        Validator::make($body, [
            'name' => ['sometimes', 'nullable', 'string'], 'description' => ['sometimes', 'nullable', 'string'], 'applies_to' => ['sometimes', 'nullable', 'string'],
            'collects_equipment' => ['sometimes', 'boolean'], 'for_client' => ['sometimes', 'nullable', 'string'],
            'steps' => ['sometimes', 'list'], 'steps.*' => ['array:title,details,does'],
        ])->validate();

        return $this->translate($body, self::FIELDS, ['for_client' => ['organization_id', Organization::class]]);
    }

    /** @return array<string, string> */
    private static function names(): array
    {
        return [...array_flip(self::FIELDS), 'organization_id' => 'for_client'];
    }
}

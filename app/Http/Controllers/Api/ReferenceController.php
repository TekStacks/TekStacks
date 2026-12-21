<?php

namespace App\Http\Controllers\Api;

use App\Catalog\ModelMatch;
use App\Http\Resources\AccessoryResource;
use App\Http\Resources\ChecklistTemplateResource;
use App\Http\Resources\CustomFieldResource;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\DeviceModelResource;
use App\Http\Resources\LocationResource;
use App\Http\Resources\MakeResource;
use App\Http\Resources\StatusResource;
use App\Http\Resources\TagSeriesResource;
use App\Http\Resources\TypeResource;
use App\Http\Resources\VendorResource;
use App\Models\Accessory;
use App\Models\AssetField;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\ChecklistTemplate;
use App\Models\Department;
use App\Models\DeviceModel;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Status;
use App\Models\Vendor;
use App\Support\PublicIds;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The lists a write names records from: Configure's lists and the device
 * library; packages add their own (the Clients package lists clients). Each route names the permissions of the stacks
 * that use it. Configure's lists are changed through ListController; the device library and
 * checklist templates are read only.
 *
 * @group Reference lists
 * The lists a write names records from: statuses, types, makes, locations, departments, accessories, vendors, custom fields, tag series, checklist templates, the device library and, for an MSP, its clients. Configure's lists can be added to, edited and archived here with `catalog.manage` (`tags.manage` for tag series), never deleted; checklist templates, the device library and clients are read only.
 */
class ReferenceController extends ApiController
{
    /**
     * List statuses
     *
     * Needs `assets.view`.
     *
     * @queryParam archived boolean true for archived ones only, false for current ones only; both without it. Example: false
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\StatusResource
     */
    public function statuses(Request $request): JsonResponse
    {
        return $this->list($request, $this->archived($request, Status::query()), StatusResource::class);
    }

    /**
     * List equipment types
     *
     * Needs `assets.view`.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\TypeResource
     */
    public function types(Request $request): JsonResponse
    {
        return $this->list($request, AssetType::query(), TypeResource::class);
    }

    /**
     * List makes
     *
     * Needs `assets.view`.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\MakeResource
     */
    public function makes(Request $request): JsonResponse
    {
        return $this->list($request, Manufacturer::query(), MakeResource::class);
    }

    /**
     * List locations
     *
     * Needs `assets.view` or `employees.view` or `network.view`.
     *
     * @queryParam archived boolean true for archived ones only, false for current ones only. Example: false
     * @queryParam client string Only this client's, for a token for all clients. Example: :client
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\LocationResource
     */
    public function locations(Request $request): JsonResponse
    {
        return $this->list($request, $this->archived($request, Location::query()), LocationResource::class);
    }

    /**
     * List departments
     *
     * Needs `assets.view` or `employees.view`.
     *
     * @queryParam archived boolean true for archived ones only, false for current ones only. Example: false
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\DepartmentResource
     */
    public function departments(Request $request): JsonResponse
    {
        return $this->list($request, $this->archived($request, Department::query()), DepartmentResource::class);
    }

    /**
     * List accessories
     *
     * Needs `assets.view`.
     *
     * @queryParam archived boolean true for archived ones only, false for current ones only. Example: false
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\AccessoryResource
     */
    public function accessories(Request $request): JsonResponse
    {
        return $this->list($request, $this->archived($request, Accessory::query()), AccessoryResource::class);
    }

    /**
     * List vendors
     *
     * Needs `assets.view` or `services.view` or `licenses.view` or `network.view`.
     *
     * @queryParam archived boolean true for archived ones only, false for current ones only. Example: false
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\VendorResource
     */
    public function vendors(Request $request): JsonResponse
    {
        return $this->list($request, $this->archived($request, Vendor::query()), VendorResource::class);
    }

    /**
     * List custom fields
     *
     * Needs `assets.view`.
     *
     * @queryParam applies_to string Only fields for equipment, vendor, location or virtual_machine. No-example
     * @queryParam type string Only equipment fields for this equipment type. Example: :type
     * @queryParam archived boolean Example: false
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\CustomFieldResource
     */
    public function customFields(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['type' => ['sometimes', 'string'], 'applies_to' => ['sometimes', Rule::in(AssetField::apiAppliesTo())]]);
        // Only the targets registered for the API.
        $query = AssetField::query()->whereIn('applies_to', AssetField::apiAppliesTo())->when($request->filled('applies_to'), fn ($q) => $q->for($request->query('applies_to')));
        if ($request->filled('type')) {
            // A field for no type applies to every type, as on the equipment form.
            $query->forType(PublicIds::key(AssetType::class, $request->query('type')) ?? 0);
        }

        return $this->list($request, $this->archived($request, $query), CustomFieldResource::class);
    }

    /**
     * List asset tag series
     *
     * Needs `assets.view`.
     *
     * @queryParam archived boolean Example: false
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\TagSeriesResource
     */
    public function tagSeries(Request $request): JsonResponse
    {
        return $this->list($request, $this->archived($request, AssetTagSeries::query()), TagSeriesResource::class);
    }

    /**
     * List checklist templates
     *
     * Needs `checklists.view` and the plan's Checklists.
     *
     * @queryParam applies_to string employee or asset. Example: employee
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\ChecklistTemplateResource
     */
    public function checklistTemplates(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['applies_to' => ['sometimes', 'string', 'in:'.implode(',', array_keys(ChecklistTemplate::APPLIES_TO))]]);
        $tenancy = app(Tenancy::class);
        // A client's own templates, and the company's for every client.
        $query = ChecklistTemplate::query()
            ->when(! $tenancy->viewingAllOrganizations(), fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('organization_id')
                ->orWhere('organization_id', $tenancy->organization()->getKey())))
            ->when($request->filled('applies_to'), fn (Builder $q) => $q->where('applies_to', $request->query('applies_to')));

        return $this->list($request, $this->archived($request, $query), ChecklistTemplateResource::class);
    }

    /**
     * List the device library
     *
     * Makes and models with their rack size, ports and power, as a create may name them with device_model. Needs
     * `assets.view` or `network.view`.
     *
     * @queryParam type string A type key, such as switch. Example: switch
     * @queryParam make string A make's name. No-example
     * @queryParam search string Matches the make or model. Example: catalyst
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\DeviceModelResource
     */
    public function deviceLibrary(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['type' => ['sometimes', 'string', 'max:40'], 'make' => ['sometimes', 'string', 'max:100'], 'search' => ['sometimes', 'string', 'max:100']]);
        $query = DeviceModel::query()->visibleTo()
            ->when($request->filled('type'), fn (Builder $q) => $q->where('type_key', $request->query('type')))
            ->when($request->filled('make'), fn (Builder $q) => $q->where('make', $request->query('make')))
            ->when($request->filled('search'), fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('make', 'like', self::like($request->query('search')))
                ->orWhere('model', 'like', self::like($request->query('search')))
                ->orWhere('match_key', 'like', '%'.ModelMatch::key((string) $request->query('search')).'%')));

        return $this->list($request, $query, DeviceModelResource::class);
    }

    /** ?archived=true lists only archived entries, false only current ones; without it, both. */
    private function archived(Request $request, Builder $query): Builder
    {
        $this->validateQuery($request, ['archived' => ['sometimes', 'in:true,false,1,0']]);
        if (! $request->has('archived')) {
            return $query;
        }

        return in_array($request->query('archived'), ['true', '1'], true)
            ? $query->whereNotNull($query->qualifyColumn('archived_at'))
            : $query->whereNull($query->qualifyColumn('archived_at'));
    }

    public static function like(mixed $search): string
    {
        return '%'.addcslashes(trim((string) $search), '%_\\').'%';
    }
}

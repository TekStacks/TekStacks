<?php

namespace App\Http\Controllers\Api;

use App\Assets\CustomFields;
use App\Assets\TagSeries;
use App\Catalog\OrganizationLists;
use App\Catalog\Statuses;
use App\Catalog\TypesAndMakes;
use App\Catalog\Vendors;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\AccessoryResource;
use App\Http\Resources\CustomFieldResource;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\LocationResource;
use App\Http\Resources\MakeResource;
use App\Http\Resources\PublicResource;
use App\Http\Resources\StatusResource;
use App\Http\Resources\TagSeriesResource;
use App\Http\Resources\TypeResource;
use App\Http\Resources\VendorResource;
use App\Models\Accessory;
use App\Models\ApiToken;
use App\Models\AssetField;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Status;
use App\Models\Vendor;
use App\Writes\Authorize;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changes to the lists Configure manages: add, edit and archive or unarchive, through
 * the same write classes as Configure, with the token or the person as the actor. Never a delete, and never a merge of
 * types or makes, since a merge cannot be undone. Each needs catalog.manage, tag series tags.manage; the classes check
 * it again.
 *
 * @group Reference lists
 */
class ListController extends ApiController
{
    private const VENDOR_FIELDS = ['name', 'provides', 'account_number', 'website', 'address', 'notes'];

    private const LOCATION_FIELDS = ['name', 'address_line1', 'address_line2', 'city', 'region', 'postal_code', 'country', 'latitude', 'longitude', 'phones', 'notes'];

    // Locations, departments and accessories are kept per client.

    /**
     * Add a location
     *
     * Added to the client, with any of its details. The branch manager is one of the client's employees and needs
     * `employees.view` to name. Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Westside Branch
     * @bodyParam address_line1 string Street address. Example: 410 Oak Street
     * @bodyParam address_line2 string Suite, floor or building. No-example
     * @bodyParam city string Example: Peoria
     * @bodyParam region string State or region. Example: IL
     * @bodyParam postal_code string Example: 61602
     * @bodyParam country string No-example
     * @bodyParam latitude number Entered by hand, -90 to 90, kept to 7 decimals; given with longitude. The address lookup never replaces it. Example: 40.6936
     * @bodyParam longitude number Entered by hand, -180 to 180, kept to 7 decimals; given with latitude. Example: -89.589
     * @bodyParam phones object[] The whole list of numbers, in order; null or an empty list clears it. No-example
     * @bodyParam phones[].label string Up to 30 characters, such as Main or Member support fax. No-example
     * @bodyParam phones[].number string required No-example
     * @bodyParam phones[].kind string phone or fax; phone when left out. No-example
     * @bodyParam manager string The branch manager, an employee's id. No-example
     * @bodyParam notes string No-example
     * @bodyParam custom object Custom fields for locations, by key. No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\LocationResource
     */
    public function addLocation(Request $request, OrganizationLists $lists): JsonResponse
    {
        $body = $this->body($request, [...self::LOCATION_FIELDS, 'manager', 'custom']);
        $this->requireClient();
        $location = $this->named(self::locationNames(), fn () => $lists->saveLocation($this->token($request), null, $this->locationData($request, $body)));

        return $this->one($request, $location->fresh(), LocationResource::class, status: 201);
    }

    /**
     * Edit a location
     *
     * Only the fields sent change: its name and any of its details. `manager` null names none. Needs `catalog.manage`,
     * and `employees.view` to change the branch manager.
     *
     * @bodyParam name string Example: Main office
     * @bodyParam address_line1 string Street address. Example: 410 Oak Street
     * @bodyParam address_line2 string No-example
     * @bodyParam city string Example: Peoria
     * @bodyParam region string State or region. Example: IL
     * @bodyParam postal_code string Example: 61602
     * @bodyParam country string No-example
     * @bodyParam latitude number Entered by hand, with longitude; both null clears them and looks the address up again. No-example
     * @bodyParam longitude number Entered by hand, with latitude. No-example
     * @bodyParam phones object[] The whole list of numbers, in order; null or an empty list clears it. No-example
     * @bodyParam phones[].label string Up to 30 characters, such as Main or Member support fax. No-example
     * @bodyParam phones[].number string required No-example
     * @bodyParam phones[].kind string phone or fax; phone when left out. No-example
     * @bodyParam manager string The branch manager, an employee's id, or null. No-example
     * @bodyParam notes string No-example
     * @bodyParam custom object Custom fields for locations, by key; a field left out keeps its value. No-example
     *
     * @apiResource App\Http\Resources\LocationResource
     */
    public function editLocation(Request $request, string $location, OrganizationLists $lists): JsonResponse
    {
        $location = $this->find(Location::class, $location);
        $this->workIn($location);
        $body = $this->body($request, [...self::LOCATION_FIELDS, 'manager', 'custom']);
        $this->named(self::locationNames(), fn () => $lists->saveLocation($this->token($request), $location, $this->locationData($request, $body)));

        return $this->one($request, $location->fresh(), LocationResource::class);
    }

    /**
     * Archive a location
     *
     * It stops being offered; what already names it keeps it. Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\LocationResource
     */
    public function archiveLocation(Request $request, string $location, OrganizationLists $lists): JsonResponse
    {
        return $this->archiveEntry($request, $lists, $this->find(Location::class, $location), LocationResource::class, true);
    }

    /**
     * Unarchive a location
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\LocationResource
     */
    public function unarchiveLocation(Request $request, string $location, OrganizationLists $lists): JsonResponse
    {
        return $this->archiveEntry($request, $lists, $this->find(Location::class, $location), LocationResource::class, false);
    }

    /**
     * Add a department
     *
     * Added to the client. Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Finance
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\DepartmentResource
     */
    public function addDepartment(Request $request, OrganizationLists $lists): JsonResponse
    {
        return $this->addEntry($request, $lists, Department::class, DepartmentResource::class);
    }

    /**
     * Rename a department
     *
     * Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Accounting
     *
     * @apiResource App\Http\Resources\DepartmentResource
     */
    public function editDepartment(Request $request, string $department, OrganizationLists $lists): JsonResponse
    {
        return $this->renameEntry($request, $lists, $this->find(Department::class, $department), DepartmentResource::class);
    }

    /**
     * Archive a department
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\DepartmentResource
     */
    public function archiveDepartment(Request $request, string $department, OrganizationLists $lists): JsonResponse
    {
        return $this->archiveEntry($request, $lists, $this->find(Department::class, $department), DepartmentResource::class, true);
    }

    /**
     * Unarchive a department
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\DepartmentResource
     */
    public function unarchiveDepartment(Request $request, string $department, OrganizationLists $lists): JsonResponse
    {
        return $this->archiveEntry($request, $lists, $this->find(Department::class, $department), DepartmentResource::class, false);
    }

    /**
     * Add an accessory
     *
     * Added to the client. Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Docking station
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\AccessoryResource
     */
    public function addAccessory(Request $request, OrganizationLists $lists): JsonResponse
    {
        return $this->addEntry($request, $lists, Accessory::class, AccessoryResource::class);
    }

    /**
     * Rename an accessory
     *
     * Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: USB-C charger
     *
     * @apiResource App\Http\Resources\AccessoryResource
     */
    public function editAccessory(Request $request, string $accessory, OrganizationLists $lists): JsonResponse
    {
        return $this->renameEntry($request, $lists, $this->find(Accessory::class, $accessory), AccessoryResource::class);
    }

    /**
     * Archive an accessory
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\AccessoryResource
     */
    public function archiveAccessory(Request $request, string $accessory, OrganizationLists $lists): JsonResponse
    {
        return $this->archiveEntry($request, $lists, $this->find(Accessory::class, $accessory), AccessoryResource::class, true);
    }

    /**
     * Unarchive an accessory
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\AccessoryResource
     */
    public function unarchiveAccessory(Request $request, string $accessory, OrganizationLists $lists): JsonResponse
    {
        return $this->archiveEntry($request, $lists, $this->find(Accessory::class, $accessory), AccessoryResource::class, false);
    }

    // Vendors are shared by every client.

    /**
     * Add a vendor
     *
     * Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: CDW
     * @bodyParam provides string What they supply. Example: Laptops and docks
     * @bodyParam account_number string The company's account number with them. No-example
     * @bodyParam website string A URL. Example: https://www.cdw.com
     * @bodyParam address string No-example
     * @bodyParam notes string No-example
     * @bodyParam contacts object[] How to reach them, in order. No-example
     * @bodyParam contacts[].type string required account_rep, support, billing, sales, after_hours or other. Example: support
     * @bodyParam contacts[].label string What an other contact is; required for other. No-example
     * @bodyParam contacts[].name string No-example
     * @bodyParam contacts[].phones object[] Each with label (Main, Mobile, Direct, Fax or any other) and number. No-example
     * @bodyParam contacts[].emails object[] Each with label and address. No-example
     * @bodyParam contacts[].notes string No-example
     * @bodyParam custom object Custom fields for vendors, by key. No-example
     *
     * @apiResource 201 App\Http\Resources\VendorResource
     */
    public function addVendor(Request $request, Vendors $vendors): JsonResponse
    {
        $this->shared($request);
        $body = $this->body($request, [...self::VENDOR_FIELDS, 'contacts', 'custom']);
        $this->strings(Arr::only($body, self::VENDOR_FIELDS));
        $this->objects($body);
        $vendor = $vendors->save($this->token($request), null, $body);

        return $this->one($request, $vendor->fresh(), VendorResource::class, status: 201);
    }

    /**
     * Edit a vendor
     *
     * Only the fields sent change. `contacts`, when sent, is the whole list: a contact with the `id` of one of the
     * vendor's contacts changes it, one without is added, and contacts left out are removed. Needs `catalog.manage`.
     *
     * @bodyParam name string No-example
     * @bodyParam provides string Example: Laptops and docks
     * @bodyParam account_number string No-example
     * @bodyParam website string No-example
     * @bodyParam address string No-example
     * @bodyParam notes string No-example
     * @bodyParam contacts object[] The whole list, in order. No-example
     * @bodyParam contacts[].id string To keep and change one of its contacts: its id. No-example
     * @bodyParam contacts[].type string required account_rep, support, billing, sales, after_hours or other. Example: billing
     * @bodyParam contacts[].label string What an other contact is; required for other. No-example
     * @bodyParam contacts[].name string No-example
     * @bodyParam contacts[].phones object[] Each with label and number. No-example
     * @bodyParam contacts[].emails object[] Each with label and address. No-example
     * @bodyParam contacts[].notes string No-example
     * @bodyParam custom object Custom fields for vendors, by key; a field left out keeps its value. No-example
     *
     * @apiResource App\Http\Resources\VendorResource
     */
    public function editVendor(Request $request, string $vendor, Vendors $vendors): JsonResponse
    {
        $this->shared($request);
        $vendor = $this->find(Vendor::class, $vendor);
        $body = $this->body($request, [...self::VENDOR_FIELDS, 'contacts', 'custom']);
        $this->strings(Arr::only($body, self::VENDOR_FIELDS));
        $this->objects($body);
        $vendors->save($this->token($request), $vendor, $body);

        return $this->one($request, $vendor->fresh(), VendorResource::class);
    }

    /**
     * Archive a vendor
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\VendorResource
     */
    public function archiveVendor(Request $request, string $vendor, Vendors $vendors): JsonResponse
    {
        return $this->setVendorArchived($request, $vendor, $vendors, true);
    }

    /**
     * Unarchive a vendor
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\VendorResource
     */
    public function unarchiveVendor(Request $request, string $vendor, Vendors $vendors): JsonResponse
    {
        return $this->setVendorArchived($request, $vendor, $vendors, false);
    }

    /**
     * Add a status
     *
     * Added last. Which status is used for available, assigned and disposed is changed in TekStacks only. Needs
     * `catalog.manage`.
     *
     * @bodyParam name string required Example: In repair
     * @bodyParam color string A hex color, #6b7280 by default. Example: #f59e0b
     *
     * @apiResource 201 App\Http\Resources\StatusResource
     */
    public function addStatus(Request $request, Statuses $statuses): JsonResponse
    {
        $this->shared($request);
        $body = $this->strings($this->body($request, ['name', 'color']));
        $status = $statuses->save($this->token($request), null, [...$body, 'color' => $body['color'] ?? '#6b7280']);

        return $this->one($request, $status->fresh(), StatusResource::class, status: 201);
    }

    /**
     * Edit a status
     *
     * Only the fields sent change. Needs `catalog.manage`.
     *
     * @bodyParam name string No-example
     * @bodyParam color string A hex color. Example: #f59e0b
     *
     * @apiResource App\Http\Resources\StatusResource
     */
    public function editStatus(Request $request, string $status, Statuses $statuses): JsonResponse
    {
        $this->shared($request);
        $status = $this->find(Status::class, $status);
        $statuses->save($this->token($request), $status, $this->strings($this->body($request, ['name', 'color'])));

        return $this->one($request, $status->fresh(), StatusResource::class);
    }

    /**
     * Archive a status
     *
     * The status used for available, assigned or disposed cannot be archived (409). Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\StatusResource
     */
    public function archiveStatus(Request $request, string $status, Statuses $statuses): JsonResponse
    {
        return $this->setStatusArchived($request, $status, $statuses, true);
    }

    /**
     * Unarchive a status
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\StatusResource
     */
    public function unarchiveStatus(Request $request, string $status, Statuses $statuses): JsonResponse
    {
        return $this->setStatusArchived($request, $status, $statuses, false);
    }

    // Types and makes are never merged here.

    /**
     * Add an equipment type
     *
     * Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Tablet
     *
     * @apiResource 201 App\Http\Resources\TypeResource
     */
    public function addType(Request $request, TypesAndMakes $catalog): JsonResponse
    {
        return $this->addCatalogEntry($request, $catalog, AssetType::class, TypeResource::class);
    }

    /**
     * Rename an equipment type
     *
     * A built in type cannot be renamed (409). Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Rugged tablet
     *
     * @apiResource App\Http\Resources\TypeResource
     */
    public function editType(Request $request, string $type, TypesAndMakes $catalog): JsonResponse
    {
        return $this->renameCatalogEntry($request, $catalog, $this->find(AssetType::class, $type), TypeResource::class);
    }

    /**
     * Archive an equipment type
     *
     * The company's own type is archived; a built in one is hidden for this company only. Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\TypeResource
     */
    public function archiveType(Request $request, string $type, TypesAndMakes $catalog): JsonResponse
    {
        return $this->archiveCatalogEntry($request, $catalog, $this->find(AssetType::class, $type), TypeResource::class, true);
    }

    /**
     * Unarchive an equipment type
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\TypeResource
     */
    public function unarchiveType(Request $request, string $type, TypesAndMakes $catalog): JsonResponse
    {
        return $this->archiveCatalogEntry($request, $catalog, $this->find(AssetType::class, $type), TypeResource::class, false);
    }

    /**
     * Add a make
     *
     * Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Framework
     *
     * @apiResource 201 App\Http\Resources\MakeResource
     */
    public function addMake(Request $request, TypesAndMakes $catalog): JsonResponse
    {
        return $this->addCatalogEntry($request, $catalog, Manufacturer::class, MakeResource::class);
    }

    /**
     * Rename a make
     *
     * A built in make cannot be renamed (409). Needs `catalog.manage`.
     *
     * @bodyParam name string required Example: Framework Computer
     *
     * @apiResource App\Http\Resources\MakeResource
     */
    public function editMake(Request $request, string $make, TypesAndMakes $catalog): JsonResponse
    {
        return $this->renameCatalogEntry($request, $catalog, $this->find(Manufacturer::class, $make), MakeResource::class);
    }

    /**
     * Archive a make
     *
     * The company's own make is archived; a built in one is hidden for this company only. Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\MakeResource
     */
    public function archiveMake(Request $request, string $make, TypesAndMakes $catalog): JsonResponse
    {
        return $this->archiveCatalogEntry($request, $catalog, $this->find(Manufacturer::class, $make), MakeResource::class, true);
    }

    /**
     * Unarchive a make
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\MakeResource
     */
    public function unarchiveMake(Request $request, string $make, TypesAndMakes $catalog): JsonResponse
    {
        return $this->archiveCatalogEntry($request, $catalog, $this->find(Manufacturer::class, $make), MakeResource::class, false);
    }

    /**
     * Add a custom field
     *
     * Its kind and what it applies to are fixed once added, so stored values keep their meaning. Needs
     * `catalog.manage`.
     *
     * @bodyParam label string required Example: Cost center
     * @bodyParam kind string required text, long_text, number, date, boolean or select. Example: text
     * @bodyParam applies_to string equipment (the default), vendor, location or virtual_machine. Example: equipment
     * @bodyParam help string Shown under the field on the form. No-example
     * @bodyParam options string[] The choices, for a select. No-example
     * @bodyParam types string[] Only for these equipment types; every type without them. Example: [":type"]
     * @bodyParam required boolean Example: false
     *
     * @apiResource 201 App\Http\Resources\CustomFieldResource
     */
    public function addCustomField(Request $request, CustomFields $fields): JsonResponse
    {
        $this->shared($request);
        $body = $this->body($request, ['label', 'kind', 'applies_to', 'help', 'options', 'types', 'required']);
        $field = $this->named(['asset_type_ids' => 'types'], fn () => $fields->save($this->token($request), null, $this->fieldData($body)));

        return $this->one($request, $field->fresh(), CustomFieldResource::class, status: 201);
    }

    /**
     * Edit a custom field
     *
     * Only the fields sent change; the kind and what it applies to cannot. Needs `catalog.manage`.
     *
     * @bodyParam label string No-example
     * @bodyParam help string No-example
     * @bodyParam options string[] The choices, for a select. No-example
     * @bodyParam types string[] Only for these equipment types, replacing its types; none for every type. No-example
     * @bodyParam required boolean Example: true
     *
     * @apiResource App\Http\Resources\CustomFieldResource
     */
    public function editCustomField(Request $request, string $field, CustomFields $fields): JsonResponse
    {
        $this->shared($request);
        $field = $this->field($field);
        $body = $this->body($request, ['label', 'kind', 'applies_to', 'help', 'options', 'types', 'required']);
        if (array_key_exists('kind', $body)) {
            throw ValidationException::withMessages(['kind' => ['A field\'s kind is fixed once it is added.']]);
        }
        if (array_key_exists('applies_to', $body)) {
            throw ValidationException::withMessages(['applies_to' => ['What a field applies to is fixed once it is added.']]);
        }
        $this->named(['asset_type_ids' => 'types'], fn () => $fields->save($this->token($request), $field, $this->fieldData($body)));

        return $this->one($request, $field->fresh(), CustomFieldResource::class);
    }

    /**
     * Archive a custom field
     *
     * It leaves the form; stored values are kept. Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\CustomFieldResource
     */
    public function archiveCustomField(Request $request, string $field, CustomFields $fields): JsonResponse
    {
        return $this->setFieldArchived($request, $field, $fields, true);
    }

    /**
     * Unarchive a custom field
     *
     * Needs `catalog.manage`.
     *
     * @apiResource App\Http\Resources\CustomFieldResource
     */
    public function unarchiveCustomField(Request $request, string $field, CustomFields $fields): JsonResponse
    {
        return $this->setFieldArchived($request, $field, $fields, false);
    }

    // Tag series are kept per client.

    /**
     * Add a tag series
     *
     * Added to the client. A numbered series has TekStacks give the next tag; a pre-printed one is a batch of labels
     * bought, with its last number required. The kind and the first number are fixed once added. Needs `tags.manage`.
     *
     * @bodyParam name string required Example: Main office labels
     * @bodyParam kind string numbered (the default) or preprinted. Example: numbered
     * @bodyParam prefix string Example: IT-
     * @bodyParam suffix string No-example
     * @bodyParam padding integer Digits, 5 by default. Example: 5
     * @bodyParam range object The numbers: start (1 by default) and end (none for a numbered series without an end).
     * @bodyParam range.start integer Example: 1
     * @bodyParam range.end integer No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\TagSeriesResource
     */
    public function addTagSeries(Request $request, TagSeries $tags): JsonResponse
    {
        $body = $this->body($request, ['name', 'kind', 'prefix', 'suffix', 'padding', 'range']);
        $this->requireClient();
        $data = $this->seriesData($body, true);
        $series = $this->named(self::seriesNames(), fn () => $tags->save($this->token($request), null, [
            'kind' => AssetTagSeries::NUMBERED, 'padding' => 5, 'start_number' => 1, ...$data,
        ]));

        return $this->one($request, $series->fresh(), TagSeriesResource::class, status: 201);
    }

    /**
     * Edit a tag series
     *
     * Only the fields sent change. The kind and the first number are fixed. Needs `tags.manage`.
     *
     * @bodyParam name string No-example
     * @bodyParam prefix string No-example
     * @bodyParam suffix string No-example
     * @bodyParam padding integer No-example
     * @bodyParam range object The last number: end.
     * @bodyParam range.end integer Example: 500
     *
     * @apiResource App\Http\Resources\TagSeriesResource
     */
    public function editTagSeries(Request $request, string $series, TagSeries $tags): JsonResponse
    {
        $series = $this->find(AssetTagSeries::class, $series);
        $this->workIn($series);
        $body = $this->body($request, ['name', 'kind', 'prefix', 'suffix', 'padding', 'range']);
        if (array_key_exists('kind', $body)) {
            throw ValidationException::withMessages(['kind' => ['A series keeps its kind once it is added.']]);
        }
        $data = $this->seriesData($body, false);
        $this->named(self::seriesNames(), fn () => $tags->save($this->token($request), $series, $data));

        return $this->one($request, $series->fresh(), TagSeriesResource::class);
    }

    /**
     * Archive a tag series
     *
     * It stops being offered when adding equipment; tags already used stay. Needs `tags.manage`.
     *
     * @apiResource App\Http\Resources\TagSeriesResource
     */
    public function archiveTagSeries(Request $request, string $series, TagSeries $tags): JsonResponse
    {
        return $this->setSeriesArchived($request, $series, $tags, true);
    }

    /**
     * Unarchive a tag series
     *
     * Needs `tags.manage`.
     *
     * @apiResource App\Http\Resources\TagSeriesResource
     */
    public function unarchiveTagSeries(Request $request, string $series, TagSeries $tags): JsonResponse
    {
        return $this->setSeriesArchived($request, $series, $tags, false);
    }

    /**
     * @param  class-string<Location|Department|Accessory>  $model
     * @param  class-string<PublicResource>  $resource
     */
    private function addEntry(Request $request, OrganizationLists $lists, string $model, string $resource): JsonResponse
    {
        $body = $this->strings($this->body($request, ['name']));
        $this->requireClient();
        $entry = $lists->create($this->token($request), $model, $this->name($body));

        return $this->one($request, $entry->fresh(), $resource, status: 201);
    }

    /** @param  class-string<PublicResource>  $resource */
    private function renameEntry(Request $request, OrganizationLists $lists, Location|Department|Accessory $entry, string $resource): JsonResponse
    {
        $this->workIn($entry);
        $body = $this->strings($this->body($request, ['name']));
        $lists->rename($this->token($request), $entry, $this->name($body));

        return $this->one($request, $entry->fresh(), $resource);
    }

    /** @param  class-string<PublicResource>  $resource */
    private function archiveEntry(Request $request, OrganizationLists $lists, Location|Department|Accessory $entry, string $resource, bool $archived): JsonResponse
    {
        $this->workIn($entry);
        $this->body($request, []);
        $lists->archive($this->token($request), $entry, $archived);

        return $this->one($request, $entry->fresh(), $resource);
    }

    /**
     * @param  class-string<AssetType|Manufacturer>  $model
     * @param  class-string<PublicResource>  $resource
     */
    private function addCatalogEntry(Request $request, TypesAndMakes $catalog, string $model, string $resource): JsonResponse
    {
        $this->shared($request);
        $body = $this->strings($this->body($request, ['name']));
        $entry = $catalog->create($this->token($request), $model, $this->name($body));

        return $this->one($request, $entry->fresh(), $resource, status: 201);
    }

    /** @param  class-string<PublicResource>  $resource */
    private function renameCatalogEntry(Request $request, TypesAndMakes $catalog, AssetType|Manufacturer $entry, string $resource): JsonResponse
    {
        $this->shared($request);
        $body = $this->strings($this->body($request, ['name']));
        $catalog->rename($this->token($request), $entry, $this->name($body));

        return $this->one($request, $entry->fresh(), $resource);
    }

    /** @param  class-string<PublicResource>  $resource */
    private function archiveCatalogEntry(Request $request, TypesAndMakes $catalog, AssetType|Manufacturer $entry, string $resource, bool $archived): JsonResponse
    {
        $this->shared($request);
        $this->body($request, []);
        $catalog->archive($this->token($request), $entry, $archived);

        return $this->one($request, $entry->fresh(), $resource);
    }

    private function setVendorArchived(Request $request, string $vendor, Vendors $vendors, bool $archived): JsonResponse
    {
        $this->shared($request);
        $vendor = $this->find(Vendor::class, $vendor);
        $this->body($request, []);
        $vendors->archive($this->token($request), $vendor, $archived);

        return $this->one($request, $vendor->fresh(), VendorResource::class);
    }

    private function setStatusArchived(Request $request, string $status, Statuses $statuses, bool $archived): JsonResponse
    {
        $this->shared($request);
        $status = $this->find(Status::class, $status);
        $this->body($request, []);
        $statuses->archive($this->token($request), $status, $archived);

        return $this->one($request, $status->fresh(), StatusResource::class);
    }

    /** A custom field the API may address: only one for a target registered for the API (CustomFieldTargets). */
    private function field(string $field): AssetField
    {
        return $this->find(AssetField::query()->whereIn('applies_to', AssetField::apiAppliesTo()), $field);
    }

    private function setFieldArchived(Request $request, string $field, CustomFields $fields, bool $archived): JsonResponse
    {
        $this->shared($request);
        $field = $this->field($field);
        $this->body($request, []);
        $fields->archive($this->token($request), $field, $archived);

        return $this->one($request, $field->fresh(), CustomFieldResource::class);
    }

    private function setSeriesArchived(Request $request, string $series, TagSeries $tags, bool $archived): JsonResponse
    {
        $series = $this->find(AssetTagSeries::class, $series);
        $this->workIn($series);
        $this->body($request, []);
        $tags->archive($this->token($request), $series, $archived);

        return $this->one($request, $series->fresh(), TagSeriesResource::class);
    }

    /**
     * Before a change to a list every client shares (vendors, statuses, types, makes, custom fields): a token for one
     * client may change only that client's lists, since a shared list reaches every other client too.
     */
    private function shared(Request $request): void
    {
        $actor = $this->token($request);
        if ($actor instanceof ApiToken && $actor->organization_id !== null) {
            throw new HttpResponseException(AuthenticateApiToken::error(403, 'A token for one client cannot change a list every client shares.'));
        }
    }

    /**
     * Plain text fields are text: a number or a list where a name goes is refused by name, never cast.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function strings(array $body): array
    {
        Validator::make($body, array_fill_keys(array_keys($body), ['nullable', 'string']))->validate();

        return $body;
    }

    /**
     * Contacts are a list of objects and custom values an object: anything else is refused by name.
     *
     * @param  array<string, mixed>  $body
     */
    private function objects(array $body): void
    {
        Validator::make($body, ['contacts' => ['sometimes', 'list'], 'contacts.*' => ['array'], 'custom' => ['sometimes', 'nullable', 'array']])->validate();
    }

    /**
     * A location's body as OrganizationLists takes it: the manager, an employee of the client, resolved to its key.
     * Naming one needs employees.view before it is looked up, so a refusal never says whether that employee exists.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function locationData(Request $request, array $body): array
    {
        if (array_key_exists('manager', $body)) {
            Authorize::to($this->token($request), 'employees.view');
        }
        $this->strings([...Arr::except(Arr::only($body, self::LOCATION_FIELDS), ['phones', 'latitude', 'longitude']), ...Arr::only($body, ['manager'])]);
        Validator::make($body, ['phones' => ['sometimes', 'nullable', 'array'], 'custom' => ['sometimes', 'nullable', 'array']])->validate();

        return $this->translate($body, [...array_combine(self::LOCATION_FIELDS, self::LOCATION_FIELDS), 'custom' => 'custom'],
            ['manager' => ['manager_employee_id', Employee::class]]);
    }

    /** @return array<string, string> */
    private static function locationNames(): array
    {
        return [...array_combine(self::LOCATION_FIELDS, self::LOCATION_FIELDS), 'manager_employee_id' => 'manager'];
    }

    /** @param  array<string, mixed>  $body */
    private function name(array $body): string
    {
        Validator::make($body, ['name' => ['required', 'string']])->validate();

        return $body['name'];
    }

    /**
     * The body as CustomFields takes it, the types resolved to their keys.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function fieldData(array $body): array
    {
        Validator::make($body, [
            'label' => ['sometimes', 'nullable', 'string'], 'help' => ['nullable', 'string'], 'kind' => ['sometimes', 'nullable', 'string'],
            'applies_to' => ['sometimes', 'nullable', 'string', Rule::in(AssetField::apiAppliesTo())],
            'types' => ['sometimes', 'nullable', 'array'], 'types.*' => ['string'], 'required' => ['sometimes', 'boolean'],
        ])->validate();

        return [...$this->translate($body, ['label' => 'label', 'help' => 'help', 'kind' => 'kind', 'applies_to' => 'applies_to', 'options' => 'options', 'required' => 'required']),
            ...(array_key_exists('types', $body) ? ['asset_type_ids' => array_map(fn ($id) => $this->key(AssetType::class, $id, 'types'), array_values($body['types'] ?? []))] : [])];
    }

    /**
     * The body as TagSeries takes it: `range` is the first and last number, as the series reads.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function seriesData(array $body, bool $creating): array
    {
        Validator::make($body, [
            'name' => ['sometimes', 'nullable', 'string'], 'kind' => ['sometimes', 'string'], 'prefix' => ['nullable', 'string'], 'suffix' => ['nullable', 'string'],
            'range' => ['sometimes', 'array:start,end'],
        ], ['range.array' => 'The range takes start and end only.'])->validate();
        if (! $creating && array_key_exists('start', $body['range'] ?? [])) {
            throw ValidationException::withMessages(['range.start' => ['A series keeps its first number once it is added.']]);
        }

        $data = $this->translate($body, ['name' => 'name', 'kind' => 'kind', 'prefix' => 'prefix', 'suffix' => 'suffix', 'padding' => 'padding']);
        foreach (['start' => 'start_number', 'end' => 'end_number'] as $field => $column) {
            if (array_key_exists($field, $body['range'] ?? [])) {
                $data[$column] = $body['range'][$field];
            }
        }

        return $data;
    }

    /** @return array<string, string> */
    private static function seriesNames(): array
    {
        return ['start_number' => 'range.start', 'end_number' => 'range.end'];
    }
}

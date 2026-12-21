<?php

namespace App\Http\Controllers\Api;

use App\Assets\WarrantyContracts;
use App\Http\Resources\WarrantyContractResource;
use App\Models\Asset;
use App\Models\Vendor;
use App\Models\WarrantyContract;
use App\Tenancy\OrganizationScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Warranty contracts: read with assets.view, added, edited and attached to
 * equipment with assets.update, through WarrantyContracts with the token as the actor.
 *
 * @group Assets
 *
 * @subgroup Warranty contracts
 */
class WarrantyContractController extends ApiController
{
    /** The API's name to the contract's column. */
    private const FIELDS = [
        'name' => 'name', 'order_number' => 'order_number', 'contract_number' => 'contract_number', 'coverage' => 'coverage',
        'purchased_on' => 'purchased_at', 'starts_on' => 'starts_at', 'ends_on' => 'ends_at', 'cost' => 'cost', 'notes' => 'notes',
    ];

    /**
     * List warranty contracts
     *
     * Needs `assets.view`.
     *
     * @queryParam search string Matches the name or contract number. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\WarrantyContractResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['search' => ['sometimes', 'string', 'max:100']]);
        $query = WarrantyContract::query()->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
            ->where('name', 'like', ReferenceController::like($request->query('search')))
            ->orWhere('contract_number', 'like', ReferenceController::like($request->query('search')))));

        return $this->list($request, $query, WarrantyContractResource::class);
    }

    /**
     * Get a warranty contract
     *
     * Needs `assets.view`.
     *
     * @apiResource App\Http\Resources\WarrantyContractResource
     */
    public function show(Request $request, string $contract): JsonResponse
    {
        return $this->one($request, $this->find(WarrantyContract::class, $contract), WarrantyContractResource::class);
    }

    /**
     * Add a warranty contract
     *
     * Needs `assets.update`.
     *
     * @bodyParam name string required Example: Dell ProSupport 3 year
     * @bodyParam order_number string No-example
     * @bodyParam contract_number string Example: PS-55120
     * @bodyParam coverage string No-example
     * @bodyParam purchased_on string YYYY-MM-DD. No-example
     * @bodyParam starts_on string YYYY-MM-DD. Example: 2026-01-01
     * @bodyParam ends_on string YYYY-MM-DD. Example: 2029-01-01
     * @bodyParam cost number No-example
     * @bodyParam vendor string A vendor's id. Example: :vendor
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\WarrantyContractResource
     */
    public function store(Request $request, WarrantyContracts $contracts): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::FIELDS), 'vendor']);
        $this->requireClient();
        $contract = $this->named(self::names(), fn () => $contracts->save($this->token($request), null, $this->data($body)));

        return $this->one($request, $contract->fresh(), WarrantyContractResource::class, status: 201);
    }

    /**
     * Edit a warranty contract
     *
     * Only the fields sent change. Needs `assets.update`.
     *
     * @bodyParam name string No-example
     * @bodyParam order_number string No-example
     * @bodyParam contract_number string Example: PS-55120
     * @bodyParam coverage string No-example
     * @bodyParam purchased_on string YYYY-MM-DD. No-example
     * @bodyParam starts_on string YYYY-MM-DD. Example: 2026-01-01
     * @bodyParam ends_on string YYYY-MM-DD. Example: 2029-01-01
     * @bodyParam cost number No-example
     * @bodyParam vendor string A vendor's id. Example: :vendor
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\WarrantyContractResource
     */
    public function update(Request $request, string $contract, WarrantyContracts $contracts): JsonResponse
    {
        $contract = $this->find(WarrantyContract::class, $contract);
        $this->workIn($contract);
        $body = $this->body($request, [...array_keys(self::FIELDS), 'vendor']);
        $this->named(self::names(), fn () => $contracts->save($this->token($request), $contract, $this->data($body)));

        return $this->one($request, $contract->fresh(), WarrantyContractResource::class);
    }

    /**
     * Put equipment under it
     *
     * Equipment of the contract's client; disposed equipment is skipped. meta.attached says how many. Needs
     * `assets.update`.
     *
     * @bodyParam equipment string[] required Equipment ids, up to 500. Example: [":asset"]
     *
     * @apiResource App\Http\Resources\WarrantyContractResource
     */
    public function attach(Request $request, string $contract, WarrantyContracts $contracts): JsonResponse
    {
        $contract = $this->find(WarrantyContract::class, $contract);
        $this->workIn($contract);
        $body = $this->body($request, ['equipment']);
        Validator::make($body, ['equipment' => ['required', 'array', 'min:1', 'max:500'], 'equipment.*' => ['string']])->validate();

        $found = Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $contract->organization_id)
            ->whereIn('public_id', $body['equipment'])->get()->keyBy('public_id');
        $missing = collect($body['equipment'])->reject(fn (string $id) => $found->has($id));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages($missing->mapWithKeys(fn (string $id, int $i) => ["equipment.{$i}" => ['The selected equipment is invalid.']])->all());
        }

        $attached = $this->named(['warranty_contract_id' => 'equipment'], fn () => $contracts->attach($this->token($request), $contract, $found->values()));

        return (new WarrantyContractResource(WarrantyContractResource::load($contract->fresh())))->additional(['meta' => ['attached' => $attached]])->response();
    }

    /** @return array<string, string> the contract's columns to the API's names, for validation errors */
    private static function names(): array
    {
        return [...array_flip(self::FIELDS), 'vendor_id' => 'vendor'];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function data(array $body): array
    {
        Validator::make($body, [
            'purchased_on' => ['nullable', 'date_format:Y-m-d'], 'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'vendor' => ['nullable', 'string'],
        ])->validate();

        $data = [];
        foreach (self::FIELDS as $field => $column) {
            if (array_key_exists($field, $body)) {
                $data[$column] = $body[$field];
            }
        }
        if (array_key_exists('vendor', $body)) {
            $data['vendor_id'] = $this->key(Vendor::class, $body['vendor'], 'vendor');
        }

        return $data;
    }
}

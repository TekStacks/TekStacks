<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ServiceResource;
use App\Models\DocPage;
use App\Models\Service;
use App\Models\Vendor;
use App\Services\Checks\CheckService;
use App\Services\Services;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Services: domains, certificates, hosting, subscriptions and support contracts, with
 * the last expiry check, added, edited and renewed through Services with the token as the actor. Never deleted here.
 *
 * @group Software and renewals
 *
 * @subgroup Services
 *
 * @subgroupDescription Domains, certificates, hosting, subscriptions and support contracts, with the last expiry check TekStacks ran.
 */
class ServiceController extends ApiController
{
    /** The API's name to the service's column. */
    private const FIELDS = [
        'name' => 'name', 'kind' => 'kind', 'account_number' => 'account_number', 'provider_id' => 'provider_id', 'reference' => 'reference',
        'portal_url' => 'portal_url', 'cost' => 'cost', 'term' => 'term', 'quantity' => 'quantity', 'purchased_on' => 'purchased_on',
        'expires_on' => 'expires_on', 'auto_renew' => 'auto_renew', 'status' => 'status', 'dns_host' => 'dns_host', 'notes' => 'notes',
        'internal' => 'internal', 'issuer' => 'issuer', 'let_go' => 'let_go',
    ];

    /** The fields an edit looks the service up again after. */
    private const LOOKED_UP_AFTER = ['name', 'kind', 'hostnames', 'internal'];

    /**
     * List services
     *
     * Needs `services.view` and the plan's Domains and certificates.
     *
     * @queryParam kind string domain, certificate, hosting, subscription, support or other. No-example
     * @queryParam status string active by default, cancelled (canceled, or let go for a domain or certificate), or all. Example: active
     * @queryParam expiring boolean Expiring within 30 days, or already expired. No-example
     * @queryParam search string Matches the name, hostnames, account number or references. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\ServiceResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'kind' => ['sometimes', Rule::in(array_keys(Service::KINDS))],
            'status' => ['sometimes', Rule::in([...array_keys(Service::STATUSES), 'all'])],
            'expiring' => ['sometimes', 'in:true,false,1,0'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $query = Service::query()->when($request->filled('kind'), fn (Builder $q) => $q->where('kind', $request->query('kind')));
        $status = $request->query('status', 'active');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (self::flag($request, 'expiring')) {
            $query->expiringBy(now()->addDays(30));
        }
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('hostnames', 'like', $like)->orWhere('account_number', 'like', $like)
                ->orWhere('provider_id', 'like', $like)->orWhere('reference', 'like', $like));
        }

        return $this->list($request, $query, ServiceResource::class);
    }

    /**
     * Get a service
     *
     * With the last expiry check TekStacks ran. Needs `services.view` and the plan's Domains and certificates.
     *
     * @apiResource App\Http\Resources\ServiceResource
     */
    public function show(Request $request, string $service): JsonResponse
    {
        return $this->one($request, $this->find(Service::class, $service), ServiceResource::class);
    }

    /**
     * Add a service
     *
     * A domain is looked up at its registry: its expiry, its nameservers, DNS hosted at when none is sent, and the vendor
     * its registrar matches when none is sent. A registrar that is not a vendor is named in last_check, never added. A
     * certificate's expiry and issuer are read from what its hostnames serve, unless it is internal. A failed lookup is
     * in last_check and never stops the add. Needs `services.manage` and the plan's Domains and certificates.
     *
     * @bodyParam name string required Example: summitit.example
     * @bodyParam kind string required domain, certificate, hosting, subscription, support or other. Example: domain
     * @bodyParam vendor string A vendor's id. Example: :vendor
     * @bodyParam internal boolean A certificate from your own certificate authority (Internal CA), which has no vendor. Only for a certificate. No-example
     * @bodyParam account_number string No-example
     * @bodyParam provider_id string Their id for it. No-example
     * @bodyParam reference string No-example
     * @bodyParam portal_url string Where it is managed. No-example
     * @bodyParam cost number Example: 19.99
     * @bodyParam term string month, year, 2_years, 3_years or one_time. Example: year
     * @bodyParam quantity integer No-example
     * @bodyParam purchased_on string YYYY-MM-DD. No-example
     * @bodyParam expires_on string YYYY-MM-DD. Example: 2027-03-01
     * @bodyParam auto_renew boolean Example: true
     * @bodyParam status string active or cancelled. For a domain or certificate, send let_go instead. No-example
     * @bodyParam let_go boolean A domain or certificate dropped on purpose: no longer checked or reminded. No-example
     * @bodyParam dns_host string Where its DNS is hosted, as text. Clears dns_service. No-example
     * @bodyParam dns_service string The id of another service of the client its DNS is hosted at, never a domain or certificate. Clears dns_host. No-example
     * @bodyParam hostnames string[] Example: ["summitit.example", "www.summitit.example"]
     * @bodyParam issuer string Who issued a certificate. Each check of its hostnames replaces it, so send it only for an internal or unreachable certificate. No-example
     * @bodyParam notes string No-example
     * @bodyParam related_docs string[] Documentation page ids. Needs `docs.view`. No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\ServiceResource
     */
    public function store(Request $request, Services $services, CheckService $check): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::FIELDS), ...array_keys(self::references()), 'hostnames', 'related_docs']);
        $this->requireClient();
        $service = $this->named([...self::apiNames(self::FIELDS, self::references()), 'doc_page_ids' => 'related_docs'], fn () => $services->add($this->token($request), $this->data($body)));
        $check->lookUp($service->refresh(), $this->token($request));

        return $this->one($request, $service->fresh(), ServiceResource::class, status: 201);
    }

    /**
     * Edit a service
     *
     * Only the fields sent change. A change to the name, kind, hostnames or internal looks it up again, as on adding.
     * Needs `services.manage` and the plan's Domains and certificates.
     *
     * @bodyParam name string No-example
     * @bodyParam kind string domain, certificate, hosting, subscription, support or other. Example: domain
     * @bodyParam vendor string A vendor's id. Example: :vendor
     * @bodyParam internal boolean A certificate from your own certificate authority (Internal CA), which has no vendor. Only for a certificate. No-example
     * @bodyParam account_number string No-example
     * @bodyParam provider_id string Their id for it. No-example
     * @bodyParam reference string No-example
     * @bodyParam portal_url string Where it is managed. No-example
     * @bodyParam cost number Example: 19.99
     * @bodyParam term string month, year, 2_years, 3_years or one_time. Example: year
     * @bodyParam quantity integer No-example
     * @bodyParam purchased_on string YYYY-MM-DD. No-example
     * @bodyParam expires_on string YYYY-MM-DD. Example: 2027-03-01
     * @bodyParam auto_renew boolean Example: true
     * @bodyParam status string active or cancelled. For a domain or certificate, send let_go instead. No-example
     * @bodyParam let_go boolean A domain or certificate dropped on purpose: no longer checked or reminded. No-example
     * @bodyParam dns_host string Where its DNS is hosted, as text. Clears dns_service. No-example
     * @bodyParam dns_service string The id of another service of the client its DNS is hosted at, never a domain or certificate. Clears dns_host. No-example
     * @bodyParam hostnames string[] Example: ["summitit.example", "www.summitit.example"]
     * @bodyParam issuer string Who issued a certificate. Each check of its hostnames replaces it, so send it only for an internal or unreachable certificate. No-example
     * @bodyParam notes string No-example
     * @bodyParam related_docs string[] Documentation page ids, replacing its related pages. Needs `docs.view`. No-example
     *
     * @apiResource App\Http\Resources\ServiceResource
     */
    public function update(Request $request, string $service, Services $services, CheckService $check): JsonResponse
    {
        $service = $this->find(Service::class, $service);
        $this->workIn($service);
        $body = $this->body($request, [...array_keys(self::FIELDS), ...array_keys(self::references()), 'hostnames', 'related_docs']);
        $this->named([...self::apiNames(self::FIELDS, self::references()), 'doc_page_ids' => 'related_docs'], fn () => $services->save($this->token($request), $service, $this->data($body)));
        if ($service->wasChanged(self::LOOKED_UP_AFTER)) {
            $check->lookUp($service, $this->token($request));
        }

        return $this->one($request, $service->fresh(), ServiceResource::class);
    }

    /**
     * Record a renewal
     *
     * The expiry moves to expires_on, or one term on without it. A canceled or let go service is a 409. Needs `services.manage`
     * and the plan's Domains and certificates.
     *
     * @bodyParam expires_on string YYYY-MM-DD, after today. No-example
     *
     * @apiResource App\Http\Resources\ServiceResource
     */
    public function renew(Request $request, string $service, Services $services): JsonResponse
    {
        $service = $this->find(Service::class, $service);
        $this->workIn($service);
        $body = $this->body($request, ['expires_on']);
        Validator::make($body, ['expires_on' => ['nullable', 'date_format:Y-m-d']])->validate();

        $services->renew($this->token($request), $service, $body['expires_on'] ?? null);

        return $this->one($request, $service->fresh(), ServiceResource::class);
    }

    /**
     * The API's name to the service's key and what it names: dns_service is another service of the client that a
     * domain's DNS can be hosted at, never a domain or certificate.
     *
     * @return array<string, array{0: string, 1: class-string<Vendor>|Builder<Service>}>
     */
    private static function references(): array
    {
        return ['vendor' => ['vendor_id', Vendor::class], 'dns_service' => ['dns_service_id', Service::query()->whereNotIn('kind', ['domain', 'certificate'])]];
    }

    /**
     * Days are YYYY-MM-DD, hostnames a list, one name each, as the record reads them, and related_docs page ids.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function data(array $body): array
    {
        Validator::make($body, [
            'purchased_on' => ['nullable', 'date_format:Y-m-d'], 'expires_on' => ['nullable', 'date_format:Y-m-d'], 'vendor' => ['nullable', 'string'],
            'dns_service' => ['nullable', 'string'], 'let_go' => ['sometimes', 'boolean'],
            'hostnames' => ['nullable', 'array', 'max:500'], 'hostnames.*' => ['string', 'max:255'],
            'related_docs' => ['nullable', 'array', 'max:100'], 'related_docs.*' => ['string'],
        ])->validate();

        $data = $this->translate($body, self::FIELDS, self::references());
        if (array_key_exists('hostnames', $body)) {
            $data['hostnames'] = $body['hostnames'] === null ? null : implode("\n", array_map('trim', $body['hostnames']));
        }
        if (array_key_exists('related_docs', $body)) {
            $data['doc_page_ids'] = array_map(fn ($id) => $this->key(DocPage::class, $id, 'related_docs'), array_values($body['related_docs'] ?? []));
        }

        return $data;
    }
}

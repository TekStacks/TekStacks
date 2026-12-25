<?php

namespace App\Http\Resources;

use App\Features\Feature;
use App\Models\Service;
use Illuminate\Http\Request;

/**
 * A domain, certificate, hosting plan, subscription or support contract, for GET /v1/services, with the last expiry
 * check TekStacks ran on it. A domain or certificate carries its state (Active, Expiring, Expired or Let go) and let_go;
 * other kinds carry null for both. A domain's DNS host is the linked dns_service or the typed dns_host. Its related Documentation pages are left out for a reader without docs.view or the plan's
 * documentation.
 *
 * @property Service $resource
 */
class ServiceResource extends PublicResource
{
    public const OBJECT = 'service';

    public const WITH = ['vendor', 'dnsService', 'relatedDocs'];

    protected function fields(Request $request): array
    {
        $service = $this->resource;

        return [
            'name' => $service->name,
            'kind' => $service->kind,
            'vendor' => $this->stub('vendor'),
            'internal' => (bool) $service->internal,
            'account_number' => $service->account_number,
            'provider_id' => $service->provider_id,
            'reference' => $service->reference,
            'portal_url' => $service->portal_url,
            'cost' => $service->cost,
            'term' => $service->term,
            'quantity' => $service->quantity,
            'purchased_on' => $this->date($service->purchased_on),
            'expires_on' => $this->date($service->expires_on),
            'auto_renew' => (bool) $service->auto_renew,
            'status' => $service->status,
            'let_go' => $service->hasStates() ? $service->status === 'cancelled' : null,
            'state' => $service->state(),
            'dns_host' => $service->dns_host,
            'dns_service' => $this->stub('dnsService'),
            'nameservers' => array_values(array_filter(explode("\n", (string) $service->nameservers))),
            'hostnames' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $service->hostnames) ?: []))),
            'issuer' => $service->issuer,
            'notes' => $service->notes,
            'related_docs' => $this->whenCan('docs.view', fn () => $this->stubs('relatedDocs'), Feature::Documentation),
            'last_check' => $service->checked_at === null ? null : [
                'checked_at' => $this->time($service->checked_at),
                'found_expires_on' => $this->date($service->found_expires_on),
                'found_detail' => $service->found_detail,
                'problem' => $service->check_problem,
            ],
        ];
    }
}

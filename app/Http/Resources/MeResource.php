<?php

namespace App\Http\Resources;

use App\Features\Feature;
use App\Tenancy\ClientsMode;
use App\Tenancy\Tenancy;
use Illuminate\Http\Request;

/**
 * GET /v1/me, shaped for a company token: its name, the company, its permissions, its client, its expiry and the
 * features of the company's plan that decide what the API reaches (never the plan itself).
 *
 * @property ApiPrincipal $resource
 */
class MeResource extends PublicResource
{
    public const OBJECT = 'token';

    /** The plan features that decide what the API reaches, after `clients`, which clients mode decides (ClientsMode). */
    private const FEATURES = [Feature::Services, Feature::Licenses, Feature::Network, Feature::Documentation, Feature::Files,
        Feature::Checklists, Feature::ChangeLog];

    public function __construct(ApiPrincipal $principal)
    {
        parent::__construct($principal);
    }

    public function toArray(Request $request): array
    {
        $tenant = app(Tenancy::class)->tenant();
        $client = $this->resource->client();

        return $this->guard([
            'id' => $this->resource->publicId(),
            'object' => static::OBJECT,
            'name' => $this->resource->name(),
            'company' => ['id' => $tenant->public_id, 'name' => $tenant->name, 'short_name' => $tenant->short_name],
            'permissions' => array_values($this->resource->permissions()),
            'client' => $client === null ? null : self::stubFor($client),
            'expires_at' => $this->time($this->resource->expiresAt()),
            'features' => [...(app(ClientsMode::class)->offered($tenant) ? ['clients'] : []),
                ...collect(self::FEATURES)->filter(fn (Feature $f) => $tenant->hasFeature($f))->map->value->values()->all()],
        ]);
    }

    protected function fields(Request $request): array
    {
        return [];
    }
}

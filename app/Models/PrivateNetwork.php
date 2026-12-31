<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** A private network: an MPLS or VPLS network of one client, which its circuits of that type run into. Its name is its own in the client. */
class PrivateNetwork extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'pvn';

    /** The circuit types that run into a private network. */
    public const KINDS = ['mpls' => Circuit::KINDS['mpls'], 'vpls' => Circuit::KINDS['vpls']];

    protected $fillable = ['name', 'kind', 'notes'];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Why a circuit of the kind cannot be on it, or null when it can. */
    public function refuses(string $kind): ?string
    {
        return $kind === $this->kind ? null : "The private network \"{$this->name}\" is for {$this->kindLabel()} circuits.";
    }

    /** @return HasMany<Circuit, $this> */
    public function circuits(): HasMany
    {
        return $this->hasMany(Circuit::class);
    }

    /** @return Collection<int, Location> The locations on it by name: those with a circuit into it that is not disconnected. */
    public function locations(): Collection
    {
        return $this->circuits->reject(fn (Circuit $circuit) => $circuit->status === 'disconnected')->flatMap(fn (Circuit $circuit) => $circuit->endLocations())
            ->unique(fn (Location $location) => $location->getKey())->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Whether another of the client's private networks has the name. */
    public static function nameTaken(int $organizationId, string $name, ?self $except = null): bool
    {
        return self::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
            ->where('name', trim($name))->whereKeyNot($except?->getKey() ?? 0)->exists();
    }
}

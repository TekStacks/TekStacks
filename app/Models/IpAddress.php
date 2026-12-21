<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Network\Cidr;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An address recorded inside a subnet, and what holds it. */
class IpAddress extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'ipa';

    public const KINDS = ['static' => 'Static', 'reserved' => 'Reserved', 'dhcp' => 'DHCP reservation'];

    protected $fillable = ['address', 'kind', 'asset_id', 'virtual_machine_id', 'holder', 'hostname', 'note'];

    protected $hidden = ['packed'];

    protected static function booted(): void
    {
        static::saving(function (IpAddress $ip) {
            $packed = Cidr::pack($ip->address);
            $ip->address = inet_ntop($packed);
            $ip->packed = $packed;
        });
    }

    /** @return BelongsTo<Subnet, $this> */
    public function subnet(): BelongsTo
    {
        return $this->belongsTo(Subnet::class);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return BelongsTo<VirtualMachine, $this> The virtual machine using it, as equipment can. */
    public function virtualMachine(): BelongsTo
    {
        return $this->belongsTo(VirtualMachine::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** What holds it, in words: the equipment, the virtual machine, or the text recorded. */
    public function holderName(): ?string
    {
        return $this->asset?->networkName() ?? $this->virtualMachine?->name ?? $this->holder;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}

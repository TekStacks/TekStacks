<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Network\Cidr;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A named run of addresses inside a subnet, such as printers .50 to .99, apart from the DHCP pool. */
class IpRange extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'ipr';

    protected $fillable = ['name', 'start_address', 'end_address', 'note'];

    protected $hidden = ['start_packed', 'end_packed'];

    protected static function booted(): void
    {
        static::saving(function (IpRange $range) {
            $range->start_packed = Cidr::pack($range->start_address);
            $range->end_packed = Cidr::pack($range->end_address);
            $range->start_address = inet_ntop($range->start_packed);
            $range->end_address = inet_ntop($range->end_packed);
        });
    }

    /** @return BelongsTo<Subnet, $this> */
    public function subnet(): BelongsTo
    {
        return $this->belongsTo(Subnet::class);
    }

    public function holds(string $packed): bool
    {
        return strlen($packed) === strlen($this->start_packed) && $packed >= $this->start_packed && $packed <= $this->end_packed;
    }

    /** How many addresses it spans; capped where IPv6 makes the number meaningless. */
    public function size(): int
    {
        $start = unpack('N', substr($this->start_packed, -4))[1];
        $end = unpack('N', substr($this->end_packed, -4))[1];

        return substr($this->start_packed, 0, -4) === substr($this->end_packed, 0, -4) ? $end - $start + 1 : PHP_INT_MAX;
    }

    /** Addresses recorded inside it. */
    public function recorded(): int
    {
        return IpAddress::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('subnet_id', $this->subnet_id)
            ->where('packed', '>=', $this->start_packed)->where('packed', '<=', $this->end_packed)->count();
    }

    /** The lowest free address in it, leaving out the gateway and the DHCP pool, or null when full. */
    public function nextFree(): ?string
    {
        $subnet = $this->subnet;
        $used = $subnet->implicitlyUsed() + IpAddress::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('subnet_id', $this->subnet_id)
            ->where('packed', '>=', $this->start_packed)->where('packed', '<=', $this->end_packed)->pluck('packed')->mapWithKeys(fn ($p) => [$p => true])->all();
        $address = $this->start_packed;
        for ($i = 0; $i < 100000 && $address <= $this->end_packed; $i++) {
            if (! isset($used[$address]) && ! $subnet->inDhcpPool($address) && $subnet->cidr()->contains(inet_ntop($address))
                && $address >= $subnet->cidr()->firstHost() && $address <= $subnet->cidr()->lastHost()) {
                return inet_ntop($address);
            }
            if ($address === $this->end_packed) {
                break;
            }
            $address = Cidr::increase($address);
        }

        return null;
    }
}

<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A power circuit in a room: panel and breaker, voltage, amps and receptacle. */
class PowerCircuit extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'pwc';

    protected $fillable = ['name', 'panel', 'breaker', 'voltage', 'amps', 'receptacle', 'note'];

    protected function casts(): array
    {
        return ['voltage' => 'integer', 'amps' => 'integer'];
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasMany<PowerFeed, $this> */
    public function feeds(): HasMany
    {
        return $this->hasMany(PowerFeed::class);
    }

    /** What the circuit can carry continuously: 80 percent of voltage times amps, as electricians size it. */
    public function capacityWatts(): ?int
    {
        return $this->voltage && $this->amps ? (int) round($this->voltage * $this->amps * 0.8) : null;
    }

    public function summary(): string
    {
        return collect([$this->panel ? 'Panel '.$this->panel : null, $this->breaker ? 'breaker '.$this->breaker : null,
            $this->voltage ? $this->voltage.'V' : null, $this->amps ? $this->amps.'A' : null, $this->receptacle])->filter()->join(' · ');
    }
}

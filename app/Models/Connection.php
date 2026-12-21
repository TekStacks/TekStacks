<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link between two ends: each a piece of equipment and a port, or a
 * circuit. The path from a switch port to a server is a walk over these.
 */
class Connection extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'con';

    public const CABLE_TYPES = ['cat5e' => 'Cat5e', 'cat6' => 'Cat6', 'cat6a' => 'Cat6A', 'cat8' => 'Cat8', 'om3' => 'OM3 fiber', 'om4' => 'OM4 fiber',
        'om5' => 'OM5 fiber', 'os2' => 'OS2 fiber', 'dac' => 'DAC', 'aoc' => 'AOC', 'coax' => 'Coax', 'console' => 'Console', 'other' => 'Other'];

    public const CABLE_COLORS = ['blue' => 'Blue', 'yellow' => 'Yellow', 'green' => 'Green', 'red' => 'Red', 'orange' => 'Orange', 'gray' => 'Gray',
        'black' => 'Black', 'white' => 'White', 'purple' => 'Purple', 'pink' => 'Pink', 'aqua' => 'Aqua', 'lime' => 'Lime'];

    public const LENGTH_UNITS = ['m' => 'm', 'ft' => 'ft'];

    /** The two sides of a patch panel: front for patch cords, rear for the punch down runs. */
    public const SIDES = ['front' => 'Front', 'rear' => 'Rear'];

    protected $fillable = ['a_asset_id', 'a_port', 'a_port_number', 'a_side', 'a_circuit_id', 'z_asset_id', 'z_port', 'z_port_number', 'z_side', 'z_circuit_id',
        'cable_label', 'cable_type', 'cable_color', 'cable_length', 'cable_length_unit', 'note'];

    protected function casts(): array
    {
        return ['a_port_number' => 'integer', 'z_port_number' => 'integer', 'cable_length' => 'float'];
    }

    /** "Cat6, blue, 2 m, label A12", or null when nothing about the cable is recorded. */
    public function cableSummary(): ?string
    {
        $length = $this->cable_length !== null ? rtrim(rtrim(number_format($this->cable_length, 2, '.', ''), '0'), '.').' '.($this->cable_length_unit ?: 'm') : null;

        return collect([self::CABLE_TYPES[$this->cable_type] ?? null, isset(self::CABLE_COLORS[$this->cable_color]) ? lcfirst(self::CABLE_COLORS[$this->cable_color]) : null,
            $length, $this->cable_label ? 'label '.$this->cable_label : null])->filter()->join(', ') ?: null;
    }

    /** The side of a patch panel an end plugs into; anything recorded without one is the front. */
    public function sideOf(string $end): string
    {
        return $this->{$end.'_side'} === 'rear' ? 'rear' : 'front';
    }

    /** @return BelongsTo<Asset, $this> */
    public function aAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'a_asset_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function zAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'z_asset_id');
    }

    /** @return BelongsTo<Circuit, $this> */
    public function aCircuit(): BelongsTo
    {
        return $this->belongsTo(Circuit::class, 'a_circuit_id');
    }

    /** @return BelongsTo<Circuit, $this> */
    public function zCircuit(): BelongsTo
    {
        return $this->belongsTo(Circuit::class, 'z_circuit_id');
    }

    public function scopeTouching(Builder $query, Asset $asset): void
    {
        $query->where(fn (Builder $q) => $q->where('a_asset_id', $asset->getKey())->orWhere('z_asset_id', $asset->getKey()));
    }

    /** Which end this asset is: 'a' or 'z'. */
    public function endOf(Asset $asset): string
    {
        return (int) $this->a_asset_id === (int) $asset->getKey() ? 'a' : 'z';
    }

    public static function otherEnd(string $end): string
    {
        return $end === 'a' ? 'z' : 'a';
    }

    /** An end in words: "FW-1 fw01, port 3" or "Circuit Comcast Internet CB-88123". */
    public function describe(string $end): string
    {
        $asset = $end === 'a' ? $this->aAsset : $this->zAsset;
        $circuit = $end === 'a' ? $this->aCircuit : $this->zCircuit;
        $port = $end === 'a' ? $this->a_port : $this->z_port;

        if ($asset) {
            $side = $asset->network_role === 'patch_panel' ? ' '.$this->sideOf($end) : '';

            return $asset->networkName().($port ? ', '.$port.$side : '');
        }

        return $circuit ? 'Circuit '.$circuit->label() : 'Not recorded';
    }
}

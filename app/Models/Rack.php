<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A rack at a location, optionally in a room, with equipment and rack items (shelves, blanks) placed in it.
 * U 1 is the bottom unless the rack is numbered from the top. Half
 * depth things on a 4-post or enclosed rack can share a U with half depth things on the other face.
 */
class Rack extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'rck';

    public const TYPES = ['two_post' => '2-post open frame', 'four_post' => '4-post open frame', 'enclosed' => 'Enclosed cabinet'];

    protected $fillable = ['name', 'location_id', 'room_id', 'type', 'height_u', 'usable_u', 'numbering', 'depth_in', 'notes'];

    protected function casts(): array
    {
        return ['height_u' => 'integer', 'usable_u' => 'integer', 'depth_in' => 'integer'];
    }

    /** A deleted rack's photos stay in Files; only the link to the rack goes. */
    protected static function booted(): void
    {
        static::deleted(fn (Rack $rack) => DB::table('file_subjects')->where('subject_type', $rack->getMorphClass())->where('subject_id', $rack->getKey())->delete());
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** The highest U equipment can use. */
    public function topUsable(): int
    {
        return min($this->height_u, $this->usable_u ?: $this->height_u);
    }

    /** The U as labeled on the rack, for a U counted from the bottom. */
    public function label(int $u): int
    {
        return $this->numbering === 'top' ? $this->height_u - $u + 1 : $u;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /**
     * Shelves, blanking panels and other things in the rack that are not equipment.
     *
     * @return HasMany<RackItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(RackItem::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** Everything taking U: placed equipment and rack items. @return Collection<int, Asset|RackItem> */
    public function placed(): Collection
    {
        return $this->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereNotNull('rack_u')->with('manufacturer')->get()
            ->concat($this->items()->with('assets')->get());
    }

    /**
     * Vertical 0U equipment on the rear side rails, such as PDUs, by side.
     *
     * @return array{left: Collection<int, Asset>, right: Collection<int, Asset>}
     */
    public function verticals(): array
    {
        $all = $this->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereNotNull('rack_side')->whereNull('disposed_at')->orderBy('asset_tag')->get();

        return ['left' => $all->where('rack_side', 'left')->values(), 'right' => $all->where('rack_side', 'right')->values()];
    }

    /** Which rails a placed thing hangs on; equipment recorded without one is on the front. */
    public static function faceOf(Asset|RackItem $thing): string
    {
        return $thing->rack_face === 'rear' ? 'rear' : 'front';
    }

    /**
     * What already fills any of U $from to $from + $units - 1, other than $except. Two half depth things on
     * opposite faces share a U, except on a 2-post rack.
     */
    public function occupant(int $from, int $units, Asset|RackItem|null $except = null, ?string $depth = null, ?string $face = null): Asset|RackItem|null
    {
        return $this->firstIn($this->placed(), $from, $units, $except, $depth, $face);
    }

    /**
     * The most U $thing can fill from its starting U, or from U $u when given, before the next occupied U or the end
     * of the usable rack.
     */
    public function roomAt(Asset|RackItem $thing, ?int $u = null): int
    {
        $u = $u !== null && $u >= 1 ? $u : (int) $thing->rack_u;
        $placed = $this->placed();
        $units = 1;
        while ($u + $units <= $this->topUsable() && ! $this->firstIn($placed, $u, $units + 1, $thing, $thing->rack_depth, $thing->rack_face)) {
            $units++;
        }

        return $units;
    }

    /** @param  Collection<int, Asset|RackItem>  $placed */
    private function firstIn(Collection $placed, int $from, int $units, Asset|RackItem|null $except, ?string $depth, ?string $face): Asset|RackItem|null
    {
        $to = $from + $units - 1;
        $face = $face === 'rear' ? 'rear' : 'front';

        return $placed
            ->reject(fn (Asset|RackItem $other) => $except !== null && $other::class === $except::class && $other->getKey() === $except->getKey())
            ->filter(fn (Asset|RackItem $other) => $other->rack_u <= $to && $other->rack_u + max(1, (int) $other->rack_units) - 1 >= $from)
            ->first(fn (Asset|RackItem $other) => ! ($this->type !== 'two_post' && $depth === 'half' && $other->rack_depth === 'half' && $face !== self::faceOf($other)));
    }

    public function usedUnits(): int
    {
        return (int) $this->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereNotNull('rack_u')->sum(DB::raw('coalesce(rack_units, 1)'))
            + (int) $this->items()->sum('rack_units');
    }

    /**
     * Each U from the top down, for drawing one face: equipment or a rack item starting at its top U with how many
     * rows it spans, a U covered by something above, or empty. Full depth things mounted on the other face block
     * this face too, so they show dimmed as "ghost" rows; half depth things on the other face leave it free.
     *
     * @return
     *     list<array{u: int, asset: ?Asset, item: ?RackItem, ghost: bool, span: int, covered: bool, unusable: bool}>
     */
    public function elevation(string $face = 'front'): array
    {
        $placed = $this->placed();
        $mine = $placed->filter(fn ($t) => self::faceOf($t) === $face);
        $through = $placed->filter(fn ($t) => self::faceOf($t) !== $face && $t->rack_depth !== 'half');
        $top = fn ($t) => $t->rack_u + max(1, (int) $t->rack_units) - 1;
        $rows = [];
        for ($u = $this->height_u; $u >= 1; $u--) {
            $starting = $mine->first(fn ($t) => $top($t) === $u);
            $ghost = $starting ? null : $through->first(fn ($t) => $top($t) === $u);
            $thing = $starting ?? $ghost;
            $covered = ! $thing && $mine->concat($through)->contains(fn ($t) => $t->rack_u <= $u && $top($t) > $u);
            $rows[] = ['u' => $u, 'asset' => $thing instanceof Asset ? $thing : null, 'item' => $thing instanceof RackItem ? $thing : null,
                'ghost' => $ghost !== null, 'span' => $thing ? max(1, (int) $thing->rack_units) : 1, 'covered' => $covered, 'unusable' => $u > $this->topUsable()];
        }

        return $rows;
    }
}

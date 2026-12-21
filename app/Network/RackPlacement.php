<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Rack;
use App\Models\RackItem;
use App\Network\Concerns\WritesNetwork;
use App\Writes\Conflict;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;

/**
 * Putting equipment and rack items in a rack, the same from the equipment page and the rack page: inside the usable U,
 * not over anything else (half depth things on opposite faces can share on 4-post and enclosed racks), on the front or
 * rear rails. A full depth device on a 2-post rack is allowed and flagged, not refused. Equipment that is not rack
 * mount can sit on a shelf instead of taking U. Each needs network.manage and the plan's network, and equipment only
 * goes in a rack of its own client.
 */
final class RackPlacement
{
    use WritesNetwork;

    /** @return ?string a warning worth showing, or null */
    public function place(?Actor $actor, Asset $asset, Rack $rack, int $u, int $units, ?string $depth, ?string $face, string $field = 'rack_u'): ?string
    {
        $this->authorize($actor);

        return $this->putAt($asset, $rack, $u, $units, $depth, $face, $field);
    }

    private function putAt(Asset $asset, Rack $rack, int $u, int $units, ?string $depth, ?string $face, string $field = 'rack_u'): ?string
    {
        $this->sameClient($asset, $rack);
        [$depth, $face] = $this->check($asset, $rack, $u, $units, $depth, $face, $field);

        $asset->forceFill(['rack_id' => $rack->getKey(), 'rack_u' => $u, 'rack_units' => max(1, $units), 'rack_depth' => $depth, 'rack_face' => $face, 'rack_side' => null, 'shelf_id' => null])->save();

        return $rack->type === 'two_post' && $depth === 'full' ? 'Full depth equipment on a 2-post rack hangs by its front ears; check it has rear support.' : null;
    }

    /** Hangs equipment vertically on a rear side rail, taking no U: a 0U PDU. */
    public function mountVertical(?Actor $actor, Asset $asset, Rack $rack, string $side): ?string
    {
        $this->authorize($actor);

        return $this->hang($asset, $rack, $side);
    }

    private function hang(Asset $asset, Rack $rack, string $side): ?string
    {
        $this->sameClient($asset, $rack);
        abort_unless(array_key_exists($side, Asset::RACK_SIDES), 422);
        $asset->forceFill(['rack_id' => $rack->getKey(), 'rack_u' => null, 'rack_face' => 'rear', 'rack_side' => $side, 'shelf_id' => null])->save();

        return $rack->type === 'two_post' ? 'A 2-post rack has no rear side rails; note where it is fastened.' : null;
    }

    /**
     * The placement form's answer for equipment: in the U positions or on a side rail, and its role in the rack.
     * Validation errors come back on rack_u. @return ?string a warning worth showing, or null
     */
    public function fromForm(?Actor $actor, Asset $asset, Rack $rack, array $data): ?string
    {
        $this->authorize($actor);
        $role = array_key_exists($data['rack_role'] ?? '', Asset::RACK_ROLES) ? $data['rack_role'] : null;
        $warning = filled($data['rack_side'] ?? null)
            ? $this->hang($asset, $rack, $data['rack_side'])
            : $this->putAt($asset, $rack, (int) ($data['rack_u'] ?? 0), (int) ($data['rack_units'] ?? 1), $data['rack_depth'] ?? null, $data['rack_face'] ?? null);
        $asset->forceFill(['rack_role' => $role])->save();

        return $warning;
    }

    /** Puts a shelf, blanking panel or other rack item at U $u, or moves it there. */
    public function placeItem(?Actor $actor, RackItem $item, Rack $rack, int $u, int $units, ?string $depth, ?string $face, string $field = 'rack_u'): void
    {
        $this->authorize($actor);
        if ($item->exists && (int) $item->organization_id !== (int) $rack->organization_id) {
            throw new Conflict('A rack item only moves within its own client.');
        }
        [$depth, $face] = $this->check($item, $rack, $u, $units, $depth, $face, $field);

        $item->forceFill(['rack_id' => $rack->getKey(), 'rack_u' => $u, 'rack_units' => max(1, $units), 'rack_depth' => $depth, 'rack_face' => $face ?? 'front']);
        if (! $item->exists) {
            $item->organization_id = $rack->organization_id;
        }
        $item->save();
    }

    /** Sets equipment on a shelf: it is in the shelf's rack, takes no U of its own, and leaves any U it had. */
    public function shelve(?Actor $actor, Asset $asset, RackItem $shelf): void
    {
        $this->authorize($actor);
        abort_unless($shelf->isShelf(), 422);
        if ((int) $asset->organization_id !== (int) $shelf->organization_id) {
            throw new Conflict('Equipment only goes on a shelf of its own client.');
        }
        $asset->forceFill(['rack_id' => $shelf->rack_id, 'rack_u' => null, 'rack_face' => null, 'rack_side' => null, 'shelf_id' => $shelf->getKey()])->save();
    }

    public function remove(?Actor $actor, Asset $asset): void
    {
        $this->authorize($actor);
        $asset->forceFill(['rack_id' => null, 'rack_u' => null, 'rack_face' => null, 'rack_side' => null, 'rack_role' => null, 'shelf_id' => null])->save();
    }

    private function sameClient(Asset $asset, Rack $rack): void
    {
        if ((int) $asset->organization_id !== (int) $rack->organization_id) {
            throw new Conflict('Equipment only goes in a rack of its own client.');
        }
    }

    /** @return array{0: ?string, 1: ?string} the depth and face as stored */
    private function check(Asset|RackItem $thing, Rack $rack, int $u, int $units, ?string $depth, ?string $face, string $field): array
    {
        $units = max(1, $units);
        $depth = in_array($depth, ['full', 'half'], true) ? $depth : null;
        $face = in_array($face, ['front', 'rear'], true) ? $face : null;

        if ($u < 1 || $u + $units - 1 > $rack->topUsable()) {
            throw ValidationException::withMessages([$field => "{$rack->name} has U 1 to {$rack->topUsable()} to use."]);
        }
        if ($other = $rack->occupant($u, $units, $thing, $depth, $face)) {
            $message = $other->networkName().' is already in '.$other->rackPosition().'.';
            // On the other face it only blocks because of depth: say which one, so a wrong depth can be fixed.
            if ($rack->type !== 'two_post' && Rack::faceOf($other) !== ($face === 'rear' ? 'rear' : 'front')) {
                $name = $thing instanceof Asset ? $thing->networkName() : 'This';
                $message .= $other->rack_depth === 'half'
                    ? ' It is half depth, but '.$name.($depth === 'full' ? ' is full depth' : ' has no depth recorded').', so they cannot share the U. Set its depth to Half depth if it is.'
                    : ' It is '.($other->rack_depth === 'full' ? 'full depth' : 'of unrecorded depth').', so it fills the U front to back.';
            }
            throw ValidationException::withMessages([$field => $message]);
        }

        return [$depth, $face];
    }

    /**
     * The placement fields, shared by the equipment page, the rack page and rack items. Equipment can also hang on a
     * side rail and carry a role; rack items cannot. Without $height the form brings its own Height field.
     *
     * @return list<Component>
     */
    public static function fields(?callable $racks = null, bool $equipment = false, bool $height = true): array
    {
        $inU = fn (Get $get) => ! $equipment || blank($get('rack_side'));

        return array_values(array_filter([
            $racks ? Select::make('rack_id')->label('Rack')->placeholder('Not in a rack')->options($racks)
                ->helperText('Racks are added under Infrastructure, Racks, or on a room.') : null,
            $equipment ? Select::make('rack_side')->label('Mounting')->placeholder('In the U positions')->options(Asset::RACK_SIDES)->live()
                ->helperText('A side rail for vertical 0U equipment, such as a PDU.') : null,
            TextInput::make('rack_u')->label('Lowest U it fills')->integer()->minValue(1)->maxValue(60)->required(fn (Get $get) => $racks === null && $inU($get))->visible($inU),
            $height ? TextInput::make('rack_units')->label('Height')->suffix('U')->integer()->minValue(1)->maxValue(20)->default(1)->required($inU)->visible($inU) : null,
            Select::make('rack_depth')->label('Depth')->options(['full' => 'Full depth', 'half' => 'Half depth'])->placeholder('Not recorded')->live()->visible($inU),
            Select::make('rack_face')->label('Mounted on')->options(['front' => 'Front rails', 'rear' => 'Rear rails'])->default('front')->selectablePlaceholder(false)
                ->helperText('Rear for equipment mounted on the back of the rack, such as a PDU or a switch.')->visible($inU),
            $equipment ? Select::make('rack_role')->label('Role')->placeholder('No role')->options(Asset::RACK_ROLES)
                ->helperText('Shown on the rack drawing, and a filter on the equipment list.') : null,
        ]));
    }
}

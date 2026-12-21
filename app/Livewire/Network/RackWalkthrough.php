<?php

namespace App\Livewire\Network;

use App\Assets\AssetLookup;
use App\Assets\AssetStatus;
use App\Filament\Action;
use App\Livewire\Concerns\TakesRecordPhotos;
use App\Livewire\Concerns\UsesPhoneHandOff;
use App\Models\Asset;
use App\Models\AssetShareCode;
use App\Models\PhoneHandOff;
use App\Models\Rack;
use App\Network\RackPlacement;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Documenting a rack standing in front of it, on a phone: one U at a time from
 * the top, scan what is there to place it, add something new at that U, or skip. A rack photo can be taken on the way.
 */
#[Layout('layouts::tenant')]
class RackWalkthrough extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use TakesRecordPhotos;
    use UsesPhoneHandOff;

    public Rack $rack;

    #[Url]
    public ?int $u = null;

    #[Url]
    public string $face = 'front';

    /** A scanned or typed code that matched nothing, offered as the tag of new equipment here. */
    public ?string $unknown = null;

    /** What the last step did, shown above the current U. */
    public ?string $said = null;

    /** Equipment found in another rack or another U, waiting for "Move it here". Set only by a scan, never by the page. */
    #[Locked]
    public ?string $elsewhere = null;

    public function mount(): void
    {
        $this->face = $this->face === 'rear' ? 'rear' : 'front';
        $this->u = $this->snap($this->u ?? $this->rack->topUsable());
    }

    protected function photoSubject(): Rack
    {
        return $this->rack;
    }

    protected function photoName(): string
    {
        return $this->rack->name;
    }

    /** On a computer, rack photos come from a phone through a QR code. */
    public function phonePhotosAction(): Action
    {
        return $this->handOffAction('phonePhotos', PhoneHandOff::PHOTOS, $this->rack)->size('sm')
            ->visible(fn () => $this->canAddPhotos());
    }

    /** On a computer, a phone scans what is at each U; every value goes to found() for the U shown then. */
    public function phoneScanAction(): Action
    {
        return $this->handOffAction('phoneScan', PhoneHandOff::SCAN, $this->rack, 'rack_u')->label('Scan with your phone')
            ->icon('heroicon-m-device-phone-mobile')->size('lg')->extraAttributes(['class' => 'w-full']);
    }

    protected function handOffScanned(string $field, string $value): void
    {
        if ($field === 'rack_u') {
            $this->found($value, app(AssetLookup::class), app(RackPlacement::class));
        }
    }

    public function next(): void
    {
        $this->go(1);
    }

    public function previous(): void
    {
        $this->go(-1);
    }

    public function switchFace(): void
    {
        $this->face = $this->face === 'front' ? 'rear' : 'front';
        $this->u = $this->snap($this->rack->topUsable());
        $this->reset('unknown', 'elsewhere');
    }

    /** A scanned or typed tag, serial or QR label link: places that equipment at this U, or says why not. */
    public function found(string $code, AssetLookup $lookup, RackPlacement $placement): void
    {
        abort_unless(auth()->user()->can('network.manage'), 403);
        $this->reset('unknown', 'elsewhere', 'said');
        $code = trim($code);
        if ($code === '') {
            return;
        }

        $asset = $this->resolve($code, $lookup);
        if ($asset === null) {
            $this->unknown = mb_substr($code, 0, 100);

            return;
        }
        if ((int) $asset->rack_id === (int) $this->rack->getKey() && (int) $asset->rack_u === $this->u - max(1, (int) $asset->rack_units) + 1 && Rack::faceOf($asset) === $this->face) {
            $this->go(1, $asset->networkName().' is already here.');

            return;
        }
        if ($asset->rack_id !== null || $asset->shelf_id !== null) {
            $this->elsewhere = $asset->public_id;

            return;
        }

        $this->place($asset, $placement);
    }

    /** Moves the equipment found elsewhere to this U, after the person said so. */
    public function moveHere(RackPlacement $placement): void
    {
        abort_unless(auth()->user()->can('network.manage'), 403);
        // Checked again here, as the scan did: this rack's client, and not disposed.
        $asset = Asset::where('public_id', (string) $this->elsewhere)->where('organization_id', $this->rack->organization_id)
            ->where('status', '!=', AssetStatus::Disposed->value)->firstOrFail();
        $this->elsewhere = null;
        $this->place($asset, $placement);
    }

    private function place(Asset $asset, RackPlacement $placement): void
    {
        $units = max(1, (int) $asset->rack_units);
        try {
            // The walkthrough points at the top U of what is there; equipment is stored by its bottom U.
            $warning = $placement->place(auth()->user(), $asset, $this->rack, $this->u - $units + 1, $units, $asset->rack_depth, $this->face);
        } catch (ValidationException $e) {
            $this->addError('code', $e->errors()['rack_u'][0] ?? $e->getMessage());

            return;
        }
        $this->go(1, $asset->networkName().' placed at U'.$this->rack->label($this->u).'.'.($warning ? ' '.$warning : ''));
    }

    /** A QR label link from this company, or a tag or serial, to one piece of equipment here. */
    private function resolve(string $code, AssetLookup $lookup): ?Asset
    {
        if (preg_match('~^https://[^/]+/q/([A-Za-z0-9]+)$~', $code, $m)) {
            $asset = AssetShareCode::resolve($m[1]);

            return $asset && (int) $asset->organization_id === (int) $this->rack->organization_id ? Asset::find($asset->getKey()) : null;
        }
        $matches = $lookup->find($code)->where('organization_id', $this->rack->organization_id);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** Steps to the next (1) or previous (-1) place in the rack: an empty U, or the top of what fills several. */
    private function go(int $step, ?string $said = null): void
    {
        $stops = collect($this->rows())->reject(fn ($r) => $r['covered'] || $r['unusable'])->pluck('u')->values();
        $index = $stops->search($this->snap((int) $this->u));
        $this->u = $stops[max(0, min($stops->count() - 1, $index + $step))] ?? $this->u;
        $this->reset('unknown', 'elsewhere');
        $this->said = $said;
    }

    /** A U inside something several U tall becomes the top U of that thing. */
    private function snap(int $u): int
    {
        $rows = collect($this->rows());
        $u = max(1, min($this->rack->topUsable(), $u));
        while ($u < $this->rack->height_u && ($rows->firstWhere('u', $u)['covered'] ?? false)) {
            $u++;
        }

        return $u;
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return $this->rack->elevation($this->face);
    }

    public function render(): View
    {
        $rows = collect($this->rows());
        $stops = $rows->reject(fn ($r) => $r['covered'] || $r['unusable']);

        return view('livewire.network.rack-walkthrough', [
            'row' => $rows->firstWhere('u', $this->u),
            'position' => $stops->pluck('u')->search($this->u) + 1,
            'stops' => $stops->count(),
            'canManage' => auth()->user()->can('network.manage'),
            'canAddPhotos' => $this->canAddPhotos(),
            'moving' => $this->elsewhere ? Asset::where('public_id', $this->elsewhere)->with('rack')->first() : null,
        ])->title('Walk through '.$this->rack->name);
    }
}

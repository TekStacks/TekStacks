<?php

namespace App\Network;

use App\Assets\Lifecycle;
use App\Assets\TypeSpecs;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\IpAddress;
use App\Models\Rack;
use App\Models\RackItem;
use App\Support\CsvCell;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * A rack to share outside TekStacks: a PDF with the front and rear drawn and what is in it, and a spreadsheet with one
 * row per thing in the rack, its U and every detail from its equipment page.
 */
final class RackExport
{
    public function pdf(Rack $rack): string
    {
        $rack->loadMissing(['location', 'room']);

        return Pdf::loadView('network.rack-pdf', [
            'rack' => $rack,
            'company' => app(Tenancy::class)->tenant()?->name,
            'faces' => ['Front' => $rack->elevation('front'), 'Rear' => $rack->elevation('rear')],
            'rows' => $this->rows($rack),
            'verticals' => $rack->verticals(),
        ])->setPaper('letter', 'portrait')->setOption('isFontSubsettingEnabled', true)->output();
    }

    public function csv(Rack $rack): string
    {
        $rows = $this->rows($rack);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, CsvCell::row(array_keys($rows->first() ?? $this->blank())));
        $rows->each(fn (array $row) => fputcsv($out, CsvCell::row($row)));
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * Everything in the rack, top U first, front before rear: equipment, rack items, and what sits on each shelf.
     *
     * @return Collection<int, array<string, string|int|null>>
     */
    public function rows(Rack $rack): Collection
    {
        $rack->loadMissing(['location', 'room']);
        $assets = $rack->assets()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereNull('disposed_at')
            ->with(['type', 'manufacturer', 'statusLabel', 'location', 'room', 'vendor', 'warrantyContract', 'shelf', 'currentCustody.employee'])->get();
        $placed = $assets->whereNotNull('rack_u')->concat($rack->items()->get());
        $top = fn ($t) => $t->rack_u + max(1, (int) $t->rack_units) - 1;

        $ordered = $placed->sortBy([fn ($a, $b) => $top($b) <=> $top($a), fn ($a, $b) => Rack::faceOf($a) <=> Rack::faceOf($b)])->values();
        $rows = collect();
        foreach ($ordered as $thing) {
            $rows->push($this->row($rack, $thing));
            if ($thing instanceof RackItem && $thing->isShelf()) {
                $assets->where('shelf_id', $thing->getKey())->each(fn (Asset $a) => $rows->push($this->row($rack, $a)));
            }
        }
        $assets->whereNotNull('rack_side')->sortBy(['rack_side', 'asset_tag'])->each(fn (Asset $a) => $rows->push($this->row($rack, $a)));

        return $rows;
    }

    /** @return array<string, string|int|null> */
    private function row(Rack $rack, Asset|RackItem $thing): array
    {
        $row = $this->blank();
        $face = $thing instanceof Asset && $thing->shelf_id ? Rack::faceOf($thing->shelf) : Rack::faceOf($thing);
        $row['Rack'] = $rack->name;
        $row['Face'] = ucfirst($face);
        $row['Position'] = $thing->rackPosition();
        $row['Height (U)'] = $thing instanceof Asset && ($thing->shelf_id || $thing->rack_side) ? null : max(1, (int) $thing->rack_units);
        $row['Depth'] = $thing->rack_depth ? ucfirst($thing->rack_depth) : null;

        if ($thing instanceof RackItem) {
            $row['Kind'] = RackItem::KINDS[$thing->kind] ?? $thing->kind;
            $row['Name or hostname'] = $thing->label;
            $row['Notes'] = $thing->notes;

            return $row;
        }

        $row['Kind'] = 'Equipment';
        $row['Role'] = Asset::RACK_ROLES[$thing->rack_role] ?? null;
        $row['Asset tag'] = $thing->asset_tag;
        $row['Name or hostname'] = $thing->name;
        $row['Type'] = $thing->type?->name;
        $row['Make'] = $thing->manufacturer?->name;
        $row['Model'] = $thing->model;
        $row['Serial number'] = $thing->serial_number;
        $row['Status'] = $thing->statusLabel?->name;
        $row['Condition'] = $thing->condition?->label();
        $row['Location'] = $thing->location?->name;
        $row['Room'] = $thing->room?->name;
        $row['Department'] = $thing->departmentName();
        $row['Assigned to'] = $thing->currentCustody?->holderName();
        $row['IP addresses'] = IpAddress::where('asset_id', $thing->getKey())->pluck('address')->implode(', ') ?: null;
        $row['MAC addresses'] = $thing->macAddresses()->get()->map->formatted()->implode(', ') ?: null;
        $row['Purchased'] = $thing->purchased_at?->toDateString();
        $row['Price'] = $thing->purchase_price !== null ? number_format((float) $thing->purchase_price, 2, '.', '') : null;
        $row['Vendor'] = $thing->vendor?->name;
        $row['Order number'] = $thing->order_number;
        $row['Warranty contract'] = $thing->warrantyContract?->name;
        $row['Warranty expires'] = $thing->warranty_expires_at?->toDateString();
        $row['End of life'] = app(Lifecycle::class)->endOfLife($thing)?->toDateString();
        foreach ($this->specLabels() as $key => $label) {
            $row[$label] = $thing->specs[$key] ?? null;
        }
        foreach ($this->customFields() as $field) {
            $row[$field->label] = $field->display($thing->custom[$field->key] ?? null);
        }
        $row['Notes'] = $thing->notes;
        $row['Link'] = route('assets.show', $thing);

        return $row;
    }

    /** Every column, so rack items and equipment line up. @return array<string, null> */
    private function blank(): array
    {
        $columns = ['Rack', 'Face', 'Position', 'Height (U)', 'Depth', 'Kind', 'Role', 'Asset tag', 'Name or hostname', 'Type', 'Make', 'Model',
            'Serial number', 'Status', 'Condition', 'Location', 'Room', 'Department', 'Assigned to', 'IP addresses', 'MAC addresses', 'Purchased', 'Price',
            'Vendor', 'Order number', 'Warranty contract', 'Warranty expires', 'End of life',
            ...array_values($this->specLabels()), ...$this->customFields()->pluck('label')->all(), 'Notes', 'Link'];

        return array_fill_keys($columns, null);
    }

    /** @return array<string, string> every built in spec field, labeled once */
    private function specLabels(): array
    {
        static $labels;

        return $labels ??= collect(['server', 'network', 'printer', 'laptop', 'phone', 'monitor', 'dock'])
            ->flatMap(fn (string $type) => TypeSpecs::for($type))->unique()->all();
    }

    /** @return Collection<int, AssetField> */
    private function customFields(): Collection
    {
        return AssetField::for('equipment')->whereNull('archived_at')->orderBy('sort')->orderBy('label')->get();
    }
}

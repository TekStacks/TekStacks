<?php

namespace App\Livewire\Vendors;

use App\Catalog\CustomValues;
use App\Catalog\Vendors;
use App\Features\Feature;
use App\Filament\Action;
use App\Livewire\Configure\VendorIndex;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Service;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Models\WarrantyContract;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One vendor: what they provide, where they are, how to reach them (contacts grouped by type), custom fields, and
 * everything that came from them or went to them, each list shown only to those who may see it. Editing needs
 * catalog.manage.
 */
#[Layout('layouts::tenant')]
class VendorShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Vendor $vendor;

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('4xl')
            ->visible(fn () => auth()->user()->can('catalog.manage'))
            ->schema(fn () => VendorIndex::fields($this->vendor))
            ->fillForm(fn () => VendorIndex::formData($this->vendor))
            ->action(function (array $data) {
                app(Vendors::class)->save(auth()->user(), $this->vendor, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function render(): View
    {
        $user = auth()->user();
        $tenant = app(Tenancy::class)->tenant();
        $id = $this->vendor->getKey();

        $contacts = $this->vendor->contacts()->get();

        return view('livewire.vendors.show', [
            // Grouped in the fixed order of the types, Other contacts under their own labels.
            'contacts' => $contacts->sortBy(fn (VendorContact $c) => [array_search($c->type, array_keys(VendorContact::TYPES), true), $c->sort])
                ->groupBy(fn (VendorContact $c) => $c->typeLabel()),
            'custom' => CustomValues::rows('vendor', $this->vendor->custom),
            'lists' => array_filter([
                'Equipment bought from them' => $user->can('assets.view')
                    ? Asset::where('vendor_id', $id)->with('manufacturer')->orderBy('asset_tag')->limit(50)->get()->map(fn (Asset $a) => ['label' => $a->networkName(), 'detail' => $a->manufacturer?->name, 'url' => route('assets.show', $a)]) : null,
                'Equipment they took' => $user->can('assets.view')
                    ? Asset::where('disposal_vendor_id', $id)->orderByDesc('disposed_at')->limit(50)->get()->map(fn (Asset $a) => ['label' => $a->networkName(), 'detail' => $a->disposal_method?->label().' '.$a->disposed_at?->local()->toFormattedDateString(), 'url' => route('assets.show', $a)]) : null,
                'Warranty contracts' => $user->can('assets.view')
                    ? WarrantyContract::where('vendor_id', $id)->orderByDesc('ends_at')->get()->map(fn (WarrantyContract $c) => ['label' => $c->name, 'detail' => $c->ends_at ? 'Ends '.$c->ends_at->toFormattedDateString() : null, 'url' => null]) : null,
                'Services' => $user->can('services.view') && $tenant->hasFeature(Feature::Services)
                    ? Service::where('vendor_id', $id)->orderBy('expires_on')->get()->map(fn (Service $s) => ['label' => $s->name, 'detail' => $s->expiryLine(), 'url' => route('services.show', $s)]) : null,
                'Circuits' => $user->can('network.view') && $tenant->hasFeature(Feature::Network)
                    ? Circuit::where('vendor_id', $id)->get()->map(fn (Circuit $c) => ['label' => $c->label(), 'detail' => $c->statusLabel(), 'url' => route('network.circuits.show', $c)]) : null,
            ], fn ($list) => $list !== null && $list->isNotEmpty()),
        ])->title($this->vendor->name);
    }
}

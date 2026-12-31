<?php

namespace App\Livewire\Locations;

use App\Catalog\CustomValues;
use App\Catalog\LocationForm;
use App\Catalog\OrganizationLists;
use App\Features\Feature;
use App\Filament\Action;
use App\Livewire\Concerns\UsesPhoneHandOff;
use App\Livewire\Network\RoomShow;
use App\Locations\LocationImage;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Employee;
use App\Models\Location;
use App\Models\PhoneHandOff;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Subnet;
use App\Models\Vlan;
use App\Network\LocationConnections;
use App\Network\LocationDiagram;
use App\Network\Rooms;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One site: its address, phones, notes and custom fields, a contact card for each Employee field, the
 * people who work there and the equipment kept there, each shown only to those who may see it, and with the Network
 * feature its subnets, circuits, rooms and racks and a diagram drawn from them. With Files, one image at the top, such as
 * the front of the building: uploaded, or taken with a phone.
 */
#[Layout('layouts::tenant')]
class LocationShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use UsesPhoneHandOff;
    use WithFileUploads;

    public Location $location;

    /** A photo picked or taken for the location's image; saved as soon as it arrives. */
    public $image = null;

    /** Whether the header shows the focus point editor in place of the image. */
    public bool $adjustingImage = false;

    private function canSeeImage(): bool
    {
        return app(Tenancy::class)->tenant()->hasFeature(Feature::Files) && auth()->user()->can('files.view');
    }

    private function canSetImage(): bool
    {
        return $this->canSeeImage() && auth()->user()->can('files.manage');
    }

    /** Sets the image: turned upright, location and camera details removed. It replaces the one before. */
    public function updatedImage(LocationImage $images): void
    {
        abort_unless($this->canSetImage(), 403);
        $this->validate(['image' => ['required', 'file', 'max:25600', 'mimes:jpg,jpeg,png,webp,heic,heif']], [], ['image' => 'photo']);
        $images->set(auth()->user(), $this->location, $this->image, auth()->user());
        $this->image = null;
        $this->adjustingImage = true;
        Notification::make()->title('Image saved')->success()->send();
    }

    /** Opens the focus point editor on the image. */
    public function adjustImageAction(): Action
    {
        return Action::make('adjustImage')->label('Adjust')->color('gray')->outlined()->size('xs')
            ->visible(fn () => $this->canSetImage() && $this->location->image_file_id !== null && ! $this->adjustingImage)
            ->action(fn () => $this->adjustingImage = true);
    }

    /** Saves the point of the image the header keeps in view, as percentages of its width and height. */
    public function saveImageFocus(mixed $x, mixed $y): void
    {
        abort_unless($this->canSetImage(), 403);
        app(LocationImage::class)->focus(auth()->user(), $this->location, $x, $y);
        $this->closeImageFocus();
        Notification::make()->title('Focus saved')->success()->send();
    }

    /** Closes the focus point editor without saving. */
    public function cancelImageFocus(): void
    {
        $this->closeImageFocus();
    }

    /** Closes the editor and tells the page, which puts keyboard focus back on Adjust. */
    private function closeImageFocus(): void
    {
        $this->adjustingImage = false;
        $this->dispatch('location-image-focus-closed');
    }

    /** The image taken on a phone, through a QR code, lands here while the modal is open. */
    public function phoneImageAction(): Action
    {
        return $this->handOffAction('phoneImage', PhoneHandOff::IMAGE, $this->location)->link()->size('sm')
            ->visible(fn () => $this->canSetImage());
    }

    /** Takes the image off the location and deletes it. */
    public function removeImageAction(): Action
    {
        return Action::make('removeImage')->label('Remove')->color('danger')->outlined()->size('xs')
            ->visible(fn () => $this->canSetImage() && $this->location->image_file_id !== null)
            ->requiresConfirmation()->modalHeading('Remove this location\'s image?')
            ->modalDescription('The image is deleted. Its record stays under Files, Deleted.')
            ->action(function (LocationImage $images) {
                $images->remove(auth()->user(), $this->location, auth()->user());
                $this->adjustingImage = false;
                Notification::make()->title('Image removed')->success()->send();
            });
    }

    /** @return array<string, mixed>|null With the Network feature and network.view. */
    private function network(): ?array
    {
        if (! app(Tenancy::class)->tenant()->hasFeature(Feature::Network) || ! auth()->user()->can('network.view')) {
            return null;
        }
        $id = $this->location->getKey();
        $ends = ['aLocation', 'zLocation', 'aAsset.location', 'zAsset.location'];
        $circuits = Circuit::withEndAt($id)->with(['vendor', ...$ends, 'privateNetwork.circuits' => fn ($q) => $q->with($ends), 'upstream' => fn ($q) => $q->with($ends), 'downstream' => fn ($q) => $q->with($ends)])
            ->orderByRaw("field(status, 'active', 'planned', 'disconnected')")->orderBy('id')->get();

        return [
            'diagram' => app(LocationDiagram::class)->for($this->location),
            'subnets' => Subnet::atLocation($this->location)->with('circuit.vendor')->orderBy('version')->orderBy('range_start')->get(),
            'vlans' => Vlan::atLocation($this->location)->with('locations')->orderBy('number')->get(),
            'circuits' => $circuits,
            'connections' => app(LocationConnections::class)->for($this->location, $circuits),
            'racks' => Rack::where('location_id', $id)->count(),
            'rooms' => Room::where('location_id', $id)->withCount('racks')->orderBy('name')->get(),
            'loose' => Rack::where('location_id', $id)->whereNull('room_id')->orderBy('name')->get(),
        ];
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('2xl')
            ->visible(fn () => auth()->user()->can('catalog.manage'))
            ->schema(fn () => LocationForm::fields($this->location))
            ->fillForm(fn () => LocationForm::fill($this->location))
            ->action(function (array $data) {
                app(OrganizationLists::class)->saveLocation(auth()->user(), $this->location, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    /** Archives the location: it stops being offered, and whatever already uses it keeps it. */
    public function archiveAction(): Action
    {
        return Action::make('archive')->label('Archive')->color('gray')
            ->visible(fn () => auth()->user()->can('catalog.manage') && $this->location->archived_at === null)
            ->requiresConfirmation()->modalHeading('Archive this location?')
            ->modalDescription('It stops being offered. Whatever already uses it keeps it.')
            ->action(function () {
                app(OrganizationLists::class)->archive(auth()->user(), $this->location);
                Notification::make()->title('Archived')->success()->send();
            });
    }

    /** Brings an archived location back into the lists it is offered in. */
    public function restoreAction(): Action
    {
        return Action::make('restore')->label('Restore')->color('gray')
            ->visible(fn () => auth()->user()->can('catalog.manage') && $this->location->archived_at !== null)
            ->action(function () {
                app(OrganizationLists::class)->archive(auth()->user(), $this->location, false);
                Notification::make()->title('Restored')->success()->send();
            });
    }

    /** Rooms are optional: a location can hold racks directly. */
    public function addRoomAction(): Action
    {
        return Action::make('addRoom')->label('Add room')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('network.manage') && app(Tenancy::class)->tenant()->hasFeature(Feature::Network))
            ->schema(RoomShow::fields())
            ->action(function (array $data) {
                $room = app(Rooms::class)->add(auth()->user(), $this->location, $data);
                $this->redirectRoute('network.rooms.show', $room);
            });
    }

    public function render(): View
    {
        $user = auth()->user();

        $this->location->load('image');

        return view('livewire.locations.show', [
            'custom' => CustomValues::rows('location', $this->location->custom),
            'employeeFields' => CustomValues::employeeCards('location', $this->location->custom),
            'employees' => $user->can('employees.view')
                ? Employee::current()->where('location_id', $this->location->getKey())->with('department')->orderBy('name')->get()
                : null,
            'network' => $this->network(),
            'showImage' => $this->canSeeImage() && ($this->location->image !== null || $this->canSetImage()),
            'canSetImage' => $this->canSetImage(),
            'equipment' => $user->can('assets.view')
                ? Asset::active()->where('location_id', $this->location->getKey())->with(['type', 'manufacturer', 'currentCustody'])->orderBy('asset_tag')->get()
                : null,
        ])->title($this->location->name);
    }
}

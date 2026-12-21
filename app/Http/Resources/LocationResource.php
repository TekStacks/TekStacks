<?php

namespace App\Http\Resources;

use App\Api\ApiHost;
use App\Features\Feature;
use App\Models\Location;
use Illuminate\Http\Request;

/**
 * One of a client's locations, for /v1/locations: its name, street address, its coordinates (looked up from the address,
 * null until found, or entered by hand when `coordinates_by_hand`), its labeled phone and fax numbers (`phones`, each {label, number, kind}), branch
 * manager (an employee, shown to those who may see employees), notes and custom field values by key, and its image (read
 * only: set through /v1/locations/{location}/image), for those who may see files, with its focus point: the part the
 * location page's header keeps in view, as percentages of the image's width and height from its top left (50, 50 is
 * the center). `phone` and `fax` are read only: the
 * first number of each kind, kept for clients that knew only those two.
 *
 * @property Location $resource
 */
class LocationResource extends PublicResource
{
    public const OBJECT = 'location';

    public const WITH = ['manager', 'image'];

    protected function fields(Request $request): array
    {
        $location = $this->resource;

        return [
            'name' => $location->name,
            'address_line1' => $location->address_line1,
            'address_line2' => $location->address_line2,
            'city' => $location->city,
            'region' => $location->region,
            'postal_code' => $location->postal_code,
            'country' => $location->country,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'coordinates_by_hand' => (bool) $location->coordinates_by_hand,
            'phones' => array_map(fn (array $p) => ['label' => $p['label'] ?? null, 'number' => $p['number'], 'kind' => $p['kind'] ?? 'phone'], $location->numberedPhones()),
            'phone' => $location->phone,
            'fax' => $location->fax,
            'manager' => $this->whenCan('employees.view', fn () => $this->stub('manager')),
            'notes' => $location->notes,
            'custom' => (object) ($location->custom ?? []),
            'image' => $this->whenCan('files.view', fn () => $this->image(), Feature::Files),
            'archived_at' => $this->time($location->archived_at),
        ];
    }

    /** @return array{id: string, name: string, download: string, focus: array{x: int, y: int}}|null The image's file, where to download it and its focus point. */
    private function image(): ?array
    {
        $file = $this->related('image');

        return $file === null ? null : [
            'id' => $file->public_id,
            'name' => $file->name,
            'download' => ApiHost::url('/v1/files/'.$file->public_id.'/download'),
            'focus' => array_combine(['x', 'y'], $this->resource->imageFocus()),
        ];
    }
}

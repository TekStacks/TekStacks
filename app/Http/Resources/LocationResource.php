<?php

namespace App\Http\Resources;

use App\Api\ApiHost;
use App\Catalog\CustomValues;
use App\Features\Feature;
use App\Models\Employee;
use App\Models\Location;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;

/**
 * One of a client's locations, for /v1/locations: its name, street address, its coordinates (looked up from the address,
 * null until found, or entered by hand when `coordinates_by_hand`), its labeled phone and fax numbers (`phones`, each
 * {label, number, kind}), notes and custom field values by key (an Employee field's as {id, name, email, left}, the
 * email shown to those who may see employees), and its image (read only: set through /v1/locations/{location}/image),
 * for those who may see files, with its focus point: the part the location page's header keeps in view, as percentages
 * of the image's width and height from its top left (50, 50 is the center). `phone` and `fax` are read only: the first
 * number of each kind, kept for clients that knew only those two.
 *
 * @property Location $resource
 */
class LocationResource extends PublicResource
{
    public const OBJECT = 'location';

    public const WITH = ['image'];

    protected static function prepare(EloquentCollection $models): void
    {
        $named = CustomValues::employeesNamed('location', $models->toBase()->map(fn (Location $location) => $location->custom));
        $models->each(fn (Location $location, int $i) => $location->setRelation('customEmployees', $named[$i]));
    }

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
            'notes' => $location->notes,
            'custom' => (object) $this->custom(),
            'image' => $this->whenCan('files.view', fn () => $this->image(), Feature::Files),
            'archived_at' => $this->time($location->archived_at),
        ];
    }

    /** @return array<string, mixed> The custom field values by key, an Employee field's as who it names, the email only for those who may see employees. */
    private function custom(): array
    {
        $sees = $this->allows('employees.view');

        return array_replace($this->resource->custom ?? [], $this->related('customEmployees')->map(fn (?Employee $employee) => $employee === null ? null : [
            ...self::stubFor($employee),
            ...($sees ? ['email' => $employee->email] : []),
            'left' => ! $employee->account_enabled,
        ])->all());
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

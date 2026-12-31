<?php

namespace App\Api\Reference;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetTagSeries;
use App\Models\Change;
use App\Models\Checklist;
use App\Models\ChecklistTemplate;
use App\Models\Circuit;
use App\Models\Cluster;
use App\Models\Connection;
use App\Models\Department;
use App\Models\DocAttachment;
use App\Models\DocPage;
use App\Models\DocUploadRequest;
use App\Models\Employee;
use App\Models\File;
use App\Models\IncomingUpdate;
use App\Models\Lag;
use App\Models\License;
use App\Models\Link;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\PowerCircuit;
use App\Models\PrivateNetwork;
use App\Models\PublishedService;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Service;
use App\Models\Software;
use App\Models\Status;
use App\Models\Subnet;
use App\Models\Task;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Models\WarrantyContract;
use Illuminate\Database\Eloquent\Model;

/**
 * Real ids from the demo company for the API reference's examples (`php artisan api:reference`), keyed by the name a
 * route parameter or an example placeholder uses: `asset`, `subnet`, `location`. Children come from their parent, so
 * `/subnets/{subnet}/ranges/{range}` names a range of that subnet. Read inside the demo company's tenancy.
 */
final class ExampleIds
{
    /** @param  array<string, string>  $ids */
    public function __construct(private readonly array $ids = []) {}

    public static function fromDemo(): self
    {
        $first = fn (string $model, ?callable $where = null): ?Model => $model::query()->when($where, $where)->orderBy('id')->first();
        $asset = $first(Asset::class, fn ($q) => $q->has('lags')) ?? $first(Asset::class, fn ($q) => $q->where('port_count', '>', 0)) ?? $first(Asset::class);
        $subnet = $first(Subnet::class, fn ($q) => $q->has('ranges')->has('addresses')) ?? $first(Subnet::class);
        $rack = $first(Rack::class, fn ($q) => $q->has('items')) ?? $first(Rack::class);
        $doc = $first(DocPage::class, fn ($q) => $q->has('revisions', '>', 1)) ?? $first(DocPage::class);
        $file = $first(File::class, fn ($q) => $q->where('kind', File::UPLOAD)) ?? $first(File::class);
        $license = $first(License::class, fn ($q) => $q->has('assignments')) ?? $first(License::class);
        $checklist = $first(Checklist::class, fn ($q) => $q->open()) ?? $first(Checklist::class);

        $ids = [
            'asset' => $asset?->public_id,
            'other_asset' => $first(Asset::class, fn ($q) => $q->whereKeyNot($asset?->getKey() ?? 0)->where('port_count', '>', 0))?->public_id,
            'contract' => $first(WarrantyContract::class)?->public_id,
            'employee' => $first(Employee::class, fn ($q) => $q->current())?->public_id,
            'location' => $first(Location::class)?->public_id,
            'type' => $asset?->type?->public_id,
            'client' => $first(Organization::class)?->public_id,
            'template' => $first(ChecklistTemplate::class, fn ($q) => $q->where('applies_to', 'employee')->where('collect_equipment', false))?->public_id,
            'vendor' => $first(Vendor::class)?->public_id,
            'department' => $first(Department::class)?->public_id,
            'accessory' => $first(Accessory::class)?->public_id,
            'status' => $first(Status::class)?->public_id,
            'make' => $asset?->manufacturer?->public_id ?? $first(Manufacturer::class)?->public_id,
            'field' => $first(AssetField::class)?->public_id,
            'series' => $first(AssetTagSeries::class)?->public_id,
            'service' => $first(Service::class)?->public_id,
            'software' => $license?->software?->public_id ?? $first(Software::class)?->public_id,
            'license' => $license?->public_id,
            'seat' => $license?->assignments()->orderBy('id')->value('public_id'),
            'vlan' => $first(Vlan::class)?->public_id,
            'subnet' => $subnet?->public_id,
            'range' => $subnet?->ranges()->orderBy('id')->value('public_id'),
            'address' => $subnet?->addresses()->reorder('id')->value('public_id'),
            'circuit' => $first(Circuit::class)?->public_id,
            // An id of the right shape when there is no private network to take one from.
            'privateNetwork' => $first(PrivateNetwork::class)?->public_id ?? 'pvn_Qm7Tz2KpWx',
            'publishedService' => $first(PublishedService::class)?->public_id,
            'cluster' => $first(Cluster::class)?->public_id,
            'link' => $first(Link::class)?->public_id,
            'machine' => $first(VirtualMachine::class, fn ($q) => $q->active())?->public_id,
            'room' => $first(Room::class)?->public_id,
            'powerCircuit' => $first(PowerCircuit::class)?->public_id,
            'rack' => $rack?->public_id,
            'item' => $rack?->items()->orderBy('id')->value('public_id'),
            'lag' => $asset === null ? null : Lag::where('asset_id', $asset->getKey())->orderBy('id')->value('public_id'),
            'feed' => $asset?->powerFeeds()->orderBy('id')->value('public_id'),
            'cable' => $first(Connection::class)?->public_id,
            'number' => '1',
            'space' => $doc?->space?->public_id,
            'doc' => $doc?->public_id,
            'revision' => $doc?->revisions()->reorder('id')->value('public_id'),
            'attachment' => $first(DocAttachment::class)?->public_id,
            // The demo company has none: an id of the right shape, so the example reads true.
            'upload_request' => $first(DocUploadRequest::class)?->public_id ?? 'upr_Qm7Tz2KpWx',
            'file' => $file?->public_id,
            'version' => $file?->versions()->reorder('id')->value('public_id'),
            'upload' => str_repeat('x', 40),
            'index' => '0',
            'checklist' => $checklist?->public_id,
            'step' => $checklist?->items()->orderBy('position')->value('public_id'),
            'change' => $first(Change::class)?->public_id,
            'task' => $first(Task::class)?->public_id,
            // The demo company has none: an id of the right shape, so the example reads true.
            'update' => $first(IncomingUpdate::class)?->public_id ?? 'inc_Qm7Tz2KpWx',
        ];

        return new self(array_filter($ids, fn ($id) => $id !== null));
    }

    public function get(string $name): ?string
    {
        return $this->ids[$name] ?? null;
    }

    /** The demo record a public id names, by its prefix. */
    public function all(): array
    {
        return $this->ids;
    }
}

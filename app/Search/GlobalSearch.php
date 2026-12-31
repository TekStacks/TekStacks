<?php

namespace App\Search;

use App\Docs\PagePlaces;
use App\Features\Feature;
use App\Models\Asset;
use App\Models\Change;
use App\Models\Circuit;
use App\Models\Cluster;
use App\Models\Contact;
use App\Models\DocPage;
use App\Models\Employee;
use App\Models\File;
use App\Models\IpAddress;
use App\Models\License;
use App\Models\Link;
use App\Models\Location;
use App\Models\Service;
use App\Models\Software;
use App\Models\Subnet;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Models\WarrantyContract;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\Route;

/**
 * Search across every kind of record the user may see, grouped by kind, a few of each. Reads go through the normal
 * scopes, so a client's records show only while working in that client. Adding a kind is one entry in groups().
 */
class GlobalSearch
{
    public const PER_GROUP = 8;

    /**
     * @return list<array{title: string, results: list<array{label: string, detail: ?string, url: string}>}>
     */
    public function for(User $user, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $matching = fn (Builder $query, array $columns) => $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', $like);
            }
        })->limit(self::PER_GROUP);

        $groups = [
            'Equipment' => $user->can('assets.view') ? fn () => $matching(Asset::query()->with(['type', 'manufacturer']), ['asset_tag', 'serial_number', 'name', 'model'])
                ->get()->map(fn (Asset $a) => [
                    'label' => trim(($a->manufacturer?->name ?? '').' '.($a->model ?? '')) ?: ($a->type?->name ?? 'Equipment'),
                    'detail' => implode(' · ', array_filter([$a->asset_tag, $a->name, $a->serial_number])) ?: null,
                    'url' => route('assets.show', $a),
                ]) : null,
            'Employees' => $user->can('employees.view') ? fn () => $matching(Employee::query()->with(['location', 'department']), ['name', 'email', 'job_title'])
                ->orderByDesc('account_enabled')->orderBy('name')->get()->map(fn (Employee $e) => [
                    'label' => $e->name.($e->account_enabled ? '' : ' (left)'),
                    'detail' => implode(' · ', array_filter([$e->job_title, $e->location?->name, $e->email])) ?: null,
                    'url' => route('employees.show', $e),
                ]) : null,
            'Locations' => $user->can('assets.view') || $user->can('employees.view') ? fn () => $matching(Location::query(), ['name'])
                ->orderBy('name')->get()->map(fn (Location $l) => [
                    'label' => $l->name, 'detail' => $l->archived_at ? 'Archived' : null, 'url' => route('locations.show', $l),
                ]) : null,
            'Documentation' => $user->can('docs.view') && app(Tenancy::class)->tenant()->hasFeature(Feature::Documentation) ? fn () => self::pages($matching(DocPage::active(), ['title', 'body'])
                ->orderBy('title')->get(['id', 'public_id', 'space_id', 'parent_id', 'title', 'updated_at'])) : null,
            // Everyone sees the company's links.
            'Links' => fn () => $matching(Link::active(), ['name', 'url', 'category', 'notes'])->orderBy('name')->get()
                ->map(fn (Link $l) => ['label' => $l->name, 'detail' => implode(' · ', array_filter([$l->category, $l->host()])) ?: null, 'url' => route('links.index', ['tableSearch' => $l->name])]),
            'Files' => $user->can('files.view') && app(Tenancy::class)->tenant()->hasFeature(Feature::Files) ? fn () => $matching(File::active(), ['name', 'description'])
                ->orderBy('name')->get()->map(fn (File $f) => [
                    'label' => $f->name, 'detail' => ($f->isSnippet() ? 'Snippet' : 'Upload').' · updated '.$f->updated_at->local()->toFormattedDateString(), 'url' => route('files.show', $f),
                ]) : null,
            'Changes' => $user->can('changes.view') && app(Tenancy::class)->tenant()->hasFeature(Feature::ChangeLog) ? fn () => $matching(Change::query(), ['title', 'reason'])
                ->orderByDesc('id')->get()->map(fn (Change $c) => [
                    'label' => $c->title, 'detail' => $c->statusLabel().($c->when() ? ' · '.$c->when()->local()->toFormattedDateString() : ''), 'url' => route('changes.show', $c),
                ]) : null,
            // The Infrastructure stack: network records with the plan's Network documentation, clusters and virtual
            // machines on every plan.
            'Infrastructure' => $user->can('network.view') ? fn () => (app(Tenancy::class)->tenant()->hasFeature(Feature::Network) ? $matching(Subnet::query(), ['network', 'name'])->orderBy('range_start')->get()
                ->map(fn (Subnet $s) => ['label' => $s->network.' '.$s->name, 'detail' => 'Subnet', 'url' => route('network.subnets.show', $s)])
                ->concat($matching(IpAddress::query()->with('subnet'), ['address', 'hostname', 'holder'])->orderBy('packed')->get()
                    ->map(fn (IpAddress $ip) => ['label' => $ip->address.($ip->hostname ? ' '.$ip->hostname : ''), 'detail' => 'Address in '.$ip->subnet->network, 'url' => route('network.subnets.show', $ip->subnet)]))
                ->concat(Circuit::query()->with(['vendor', 'aLocation', 'aAsset.location', 'zLocation', 'zAsset.location', 'privateNetwork'])->where(fn (Builder $q) => $q->where('circuit_id', 'like', $like)->orWhere('account_number', 'like', $like)
                    ->orWhereHas('vendor', fn (Builder $v) => $v->where('name', 'like', $like)))->limit(self::PER_GROUP)->get()
                    ->map(fn (Circuit $c) => ['label' => $c->label(), 'detail' => 'Circuit · '.$c->endName('a').' to '.$c->endName('z'), 'url' => route('network.circuits.show', $c)]))
                ->concat($matching(Vlan::query(), ['name', 'number'])->orderBy('number')->get()
                    ->map(fn (Vlan $v) => ['label' => 'VLAN '.$v->label(), 'detail' => null, 'url' => route('network.vlans')]))
                 : collect())
                ->concat($matching(VirtualMachine::query()->with(['cluster', 'host']), ['name', 'hostname', 'os'])
                    ->orderByRaw("status = 'decommissioned'")->orderBy('name')->get()
                    ->map(fn (VirtualMachine $vm) => ['label' => $vm->name, 'detail' => implode(' · ', array_filter([$vm->kindLabel(), $vm->placeLine(), $vm->isDecommissioned() ? 'Decommissioned' : null])),
                        'url' => route('network.vms.show', $vm)])
                    ->concat($matching(Cluster::query(), ['name'])->orderBy('name')->get()
                        ->map(fn (Cluster $c) => ['label' => $c->name, 'detail' => 'Cluster · '.$c->platformLabel(), 'url' => route('network.clusters.show', $c)]))
                )
                ->take(self::PER_GROUP) : null,
            'Services' => $user->can('services.view') && app(Tenancy::class)->tenant()->hasFeature(Feature::Services) ? fn () => $matching(Service::query(), ['name', 'hostnames', 'account_number', 'provider_id', 'reference'])
                ->orderBy('expires_on')->get()->map(fn (Service $s) => [
                    'label' => $s->name, 'detail' => $s->kindLabel().($s->expiryLine() ? ' · '.$s->expiryLine() : ''), 'url' => route('services.show', $s),
                ]) : null,
            'Software' => $user->can('licenses.view') && app(Tenancy::class)->tenant()->hasFeature(Feature::Licenses) ? fn () => $matching(Software::query(), ['name', 'publisher'])
                ->orderBy('name')->get()->map(fn (Software $s) => ['label' => $s->name, 'detail' => $s->publisher, 'url' => route('software.show', $s)])
                ->concat($matching(License::query()->with('software'), ['order_number', 'name'])->get()
                    ->map(fn (License $l) => ['label' => $l->label(), 'detail' => 'License'.($l->order_number ? ' · order '.$l->order_number : ''), 'url' => route('software.show', $l->software)]))
                ->take(self::PER_GROUP) : null,
            // A vendor's contacts, by name, number or address; and with client management, the clients' contacts.
            'Contacts' => $user->can('assets.view') ? fn () => $matching(VendorContact::query()->with('vendor'), ['name', 'label', 'phones', 'emails'])->orderBy('name')->get()
                ->map(fn (VendorContact $c) => ['label' => $c->name ?? $c->typeLabel().' at '.$c->vendor->name, 'detail' => $c->typeLabel().' at '.$c->vendor->name, 'url' => route('vendors.show', $c->vendor)])
                ->concat($user->can('organizations.manage') && app(Tenancy::class)->tenant()->managesClients() && Route::has('clients.show')
                    ? $matching(Contact::query()->with('organization')->whereNotNull('organization_id'), ['name', 'email', 'phone', 'mobile'])->orderBy('name')->get()
                        ->map(fn (Contact $c) => ['label' => $c->name, 'detail' => trim(($c->role ? $c->role.' at ' : '').$c->ownerName()), 'url' => route('clients.show', $c->organization)])
                    : [])
                ->take(self::PER_GROUP) : null,
            'Vendors' => $user->can('assets.view') ? fn () => $matching(Vendor::query(), ['name', 'provides', 'account_number'])
                ->orderBy('name')->get()->map(fn (Vendor $v) => [
                    'label' => $v->name, 'detail' => $v->provides, 'url' => route('vendors.show', $v),
                ]) : null,
            'Warranty contracts' => $user->can('assets.view') ? fn () => $matching(WarrantyContract::query(), ['name', 'contract_number', 'order_number'])
                ->orderBy('name')->get()->map(fn (WarrantyContract $c) => [
                    'label' => $c->name,
                    'detail' => $c->ends_at ? 'Ends '.$c->ends_at->toFormattedDateString() : null,
                    'url' => route('assets.index', ['filters' => ['warranty_contract_id' => ['value' => $c->public_id]]]),
                ]) : null,
        ];

        return collect($groups)->filter()
            ->map(fn ($search, $title) => ['title' => $title, 'results' => $search()->values()->all()])
            ->filter(fn ($group) => $group['results'] !== [])->values()->all();
    }

    /**
     * @param  Collection<int, DocPage>  $pages
     * @return BaseCollection<int, array{label: string, detail: ?string, url: string}>
     */
    private static function pages(Collection $pages): BaseCollection
    {
        $places = PagePlaces::of($pages);

        return $pages->map(fn (DocPage $p) => [
            'label' => $p->title, 'detail' => $places[$p->getKey()].' · updated '.$p->updated_at->local()->toFormattedDateString(), 'url' => route('docs.show', $p),
        ]);
    }
}

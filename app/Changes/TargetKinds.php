<?php

namespace App\Changes;

use App\Features\Feature;
use App\Features\FeatureKey;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Cluster;
use App\Models\DocPage;
use App\Models\Employee;
use App\Models\File;
use App\Models\Location;
use App\Models\Service;
use App\Models\Subnet;
use App\Models\VirtualMachine;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a change can touch: a record in TekStacks, linked, or a thing outside it, named in words with a kind.
 */
final class TargetKinds
{
    /**
     * @var array<string, array{label: string, model: class-string<Model>, route: string, can: string, feature?:
     * FeatureKey}>
     */
    public const RECORDS = [
        'equipment' => ['label' => 'Equipment', 'model' => Asset::class, 'route' => 'assets.show', 'can' => 'assets.view'],
        'employee' => ['label' => 'Employee', 'model' => Employee::class, 'route' => 'employees.show', 'can' => 'employees.view'],
        'location' => ['label' => 'Location', 'model' => Location::class, 'route' => 'locations.show', 'can' => 'assets.view'],
        'doc_page' => ['label' => 'Documentation page', 'model' => DocPage::class, 'route' => 'docs.show', 'can' => 'docs.view'],
        'file' => ['label' => 'File or snippet', 'model' => File::class, 'route' => 'files.show', 'can' => 'files.view'],
        'circuit' => ['label' => 'Circuit', 'model' => Circuit::class, 'route' => 'network.circuits.show', 'can' => 'network.view', 'feature' => Feature::Network],
        'service' => ['label' => 'Service', 'model' => Service::class, 'route' => 'services.show', 'can' => 'services.view', 'feature' => Feature::Services],
        'subnet' => ['label' => 'Subnet', 'model' => Subnet::class, 'route' => 'network.subnets.show', 'can' => 'network.view', 'feature' => Feature::Network],
        // On every plan.
        'virtual_machine' => ['label' => 'Virtual machine', 'model' => VirtualMachine::class, 'route' => 'network.vms.show', 'can' => 'network.view'],
        'cluster' => ['label' => 'Cluster', 'model' => Cluster::class, 'route' => 'network.clusters.show', 'can' => 'network.view'],
    ];

    /** Whether the company's plan has what a record kind lives in. */
    public static function available(string $kind): bool
    {
        $feature = self::RECORDS[$kind]['feature'] ?? null;

        return $feature === null || app(Tenancy::class)->tenant()->hasFeature($feature);
    }

    /** @var array<string, string> */
    public const OUTSIDE = [
        'account' => 'User account',
        'group' => 'Group',
        'acl' => 'Permission or ACL',
        'share' => 'File share',
        'firewall' => 'Firewall rule',
        'dns' => 'DNS record',
        'other' => 'Something else',
    ];

    /** @return array<string, array<string, string>> For a grouped select. */
    public static function options(): array
    {
        return [
            'In TekStacks' => collect(self::RECORDS)->filter(fn ($k, $kind) => self::available($kind))->map(fn ($k) => $k['label'])->all(),
            'Outside TekStacks' => self::OUTSIDE,
        ];
    }

    public static function isRecord(?string $kind): bool
    {
        return isset(self::RECORDS[$kind]);
    }

    public static function label(string $kind): string
    {
        return self::RECORDS[$kind]['label'] ?? self::OUTSIDE[$kind] ?? $kind;
    }

    /**
     * A record kind's records a change here can touch: those of the client being worked in, never what it reads from the
     * company.
     *
     * @return Builder<Model>
     */
    public static function query(string $kind): Builder
    {
        $model = self::RECORDS[$kind]['model'];

        return $model::query()->when($model === DocPage::class, fn (Builder $q) => $q->ownedHere());
    }

    /** @return array<string, string> The kind's records, by public id, for picking one. */
    public static function choices(string $kind): array
    {
        return match ($kind) {
            'equipment' => Asset::query()->with(['manufacturer'])->orderBy('asset_tag')->limit(500)->get()
                ->mapWithKeys(fn (Asset $a) => [$a->public_id => self::name($a)])->all(),
            'employee' => Employee::current()->orderBy('name')->pluck('name', 'public_id')->all(),
            'location' => Location::active()->orderBy('name')->pluck('name', 'public_id')->all(),
            'doc_page' => self::query($kind)->active()->orderBy('title')->pluck('title', 'public_id')->all(),
            'file' => File::active()->orderBy('name')->pluck('name', 'public_id')->all(),
            'circuit' => Circuit::query()->with('vendor')->orderBy('kind')->get()->mapWithKeys(fn (Circuit $c) => [$c->public_id => $c->label()])->all(),
            'service' => Service::query()->orderBy('name')->pluck('name', 'public_id')->all(),
            'subnet' => Subnet::query()->orderBy('version')->orderBy('range_start')->get()->mapWithKeys(fn (Subnet $s) => [$s->public_id => $s->label()])->all(),
            'virtual_machine' => VirtualMachine::query()->active()->orderBy('name')->limit(1000)->pluck('name', 'public_id')->all(),
            'cluster' => Cluster::query()->active()->orderBy('name')->pluck('name', 'public_id')->all(),
            default => [],
        };
    }

    /** What a record is called, for the label kept with the change. */
    public static function name(Model $record): string
    {
        return match (true) {
            $record instanceof Asset => trim(implode(' ', array_filter([$record->asset_tag, $record->manufacturer?->name, $record->model]))) ?: 'Equipment',
            $record instanceof DocPage => $record->title,
            $record instanceof Subnet, $record instanceof Circuit => $record->label(),
            default => (string) ($record->name ?? 'Record'),
        };
    }
}

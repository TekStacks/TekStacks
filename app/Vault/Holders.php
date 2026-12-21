<?php

namespace App\Vault;

use App\Features\Feature;
use App\Features\FeatureKey;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Software;
use App\Models\VirtualMachine;
use App\Tenancy\ClientsMode;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

final class Holders
{
    /** @var array<class-string<Model>, array{label: string, route: string, can: string, feature?: FeatureKey}> */
    public const RECORDS = [
        Asset::class => ['label' => 'Equipment', 'route' => 'assets.show', 'can' => 'assets.view'],
        Software::class => ['label' => 'Software', 'route' => 'software.show', 'can' => 'licenses.view', 'feature' => Feature::Licenses],
        Service::class => ['label' => 'Service', 'route' => 'services.show', 'can' => 'services.view', 'feature' => Feature::Services],
        Circuit::class => ['label' => 'Circuit', 'route' => 'network.circuits.show', 'can' => 'network.view', 'feature' => Feature::Network],
        VirtualMachine::class => ['label' => 'Virtual machine', 'route' => 'network.vms.show', 'can' => 'network.view'],
        Organization::class => ['label' => 'Client', 'route' => 'clients.show', 'can' => 'organizations.manage'],
    ];

    public static function supports(Model $record): bool
    {
        return isset(self::RECORDS[$record::class]);
    }

    public static function name(Model $record): string
    {
        return match (true) {
            $record instanceof Asset => $record->displayName(),
            $record instanceof Circuit => $record->label(),
            default => (string) ($record->getAttribute('name') ?? $record->getAttribute('public_id')),
        };
    }

    public static function shortName(Model $record): string
    {
        return $record instanceof Asset && filled($record->asset_tag) ? $record->asset_tag : self::name($record);
    }

    public static function kind(Model $record): string
    {
        return self::RECORDS[$record::class]['label'] ?? class_basename($record);
    }

    public static function url(Model $record): ?string
    {
        $info = self::RECORDS[$record::class] ?? null;
        $feature = $info['feature'] ?? null;
        $tenant = app(Tenancy::class)->tenant();
        if ($info === null || ! Route::has($info['route']) || ($feature && ! $tenant->hasFeature($feature)) || ! auth()->user()?->can($info['can'])
            || ($record instanceof Organization && ! app(ClientsMode::class)->offered($tenant))) {
            return null;
        }

        return route($info['route'], $record);
    }
}

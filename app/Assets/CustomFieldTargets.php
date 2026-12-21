<?php

namespace App\Assets;

use App\Models\Tenant;
use LogicException;

/**
 * What a custom field can apply to: the core's equipment, vendors, locations and virtual machines, then whatever
 * packages add from their service provider's boot():
 *
 *     $this->app->make(CustomFieldTargets::class)->add(new CustomFieldTarget('widget', 'Widgets', Feature::Widgets, api: false));
 *
 * Read by the custom fields page, CustomFields' validation and the v1 custom fields endpoints.
 *
 * @api
 */
final class CustomFieldTargets
{
    /** @var array<string, CustomFieldTarget> */
    private array $targets = [];

    public function __construct()
    {
        $this->add(new CustomFieldTarget('equipment', 'Equipment'))
            ->add(new CustomFieldTarget('vendor', 'Vendors'))
            ->add(new CustomFieldTarget('location', 'Locations'))
            ->add(new CustomFieldTarget('virtual_machine', 'Virtual machines'));
    }

    public function add(CustomFieldTarget $target): static
    {
        if (isset($this->targets[$target->key])) {
            throw new LogicException("A custom field target named {$target->key} is already registered.");
        }
        $this->targets[$target->key] = $target;

        return $this;
    }

    /** @return array<string, CustomFieldTarget> by key, in the order they were added */
    public function all(): array
    {
        return $this->targets;
    }

    /** The label of a target, or its key when no package registers it any more. */
    public function label(string $key): string
    {
        return $this->targets[$key]->label ?? $key;
    }

    /** Whether this company may add a field for $key: a registered target whose feature, if any, it has. */
    public function allows(Tenant $tenant, string $key): bool
    {
        $target = $this->targets[$key] ?? null;

        return $target !== null && ($target->feature === null || $tenant->hasFeature($target->feature));
    }

    /** @return array<string, string> key => label of the targets this company may add a field for, plus $keep */
    public function offered(Tenant $tenant, ?string $keep = null): array
    {
        return collect($this->targets)
            ->filter(fn (CustomFieldTarget $target) => $target->key === $keep || $this->allows($tenant, $target->key))
            ->map(fn (CustomFieldTarget $target) => $target->label)
            ->all();
    }

    /** @return list<string> the keys the v1 API lists and accepts */
    public function api(): array
    {
        return array_keys(array_filter($this->targets, fn (CustomFieldTarget $target) => $target->api));
    }
}

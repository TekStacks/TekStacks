<?php

namespace App\Billing;

use App\Features\FeatureKey;
use App\Models\Tenant;
use App\Models\User;
use Closure;

/**
 * What packages own under the plan features, read by FeatureData, CompanyDeleter and the billing package's PlanFeatures
 * and LostFeatures, and the onboarding emails their work makes unnecessary, read by TrialEmails. A package adds them
 * from its service provider's boot():
 *
 *     $this->app->make(OwnedDataRegistry::class)
 *         ->add(new OwnedData(WidgetFeature::Widgets, counts: fn (Tenant $tenant) => [...], tables: ['widgets']))
 *         ->trialEmailDone('onboarding-widgets', fn (Tenant $tenant, User $user) => Widget::query()->exists());
 *
 * A feature may have several entries: their counts and tables join the core's own, and the first line given wins.
 *
 * @api
 */
final class OwnedDataRegistry
{
    /** @var list<OwnedData> */
    private array $entries = [];

    /** @var array<string, Closure(Tenant, User): bool> */
    private array $trialEmailsDone = [];

    public function add(OwnedData $entry): static
    {
        $this->entries[] = $entry;

        return $this;
    }

    /** Skips the onboarding email with this key for a person when $done says it is already done. */
    public function trialEmailDone(string $key, Closure $done): static
    {
        $this->trialEmailsDone[$key] = $done;

        return $this;
    }

    /** @return list<OwnedData> in the order they were added */
    public function all(): array
    {
        return $this->entries;
    }

    /** @return list<OwnedData> the entries for $feature, in the order they were added */
    public function for(FeatureKey $feature): array
    {
        return array_values(array_filter($this->entries, fn (OwnedData $entry) => $entry->feature->value === $feature->value));
    }

    /** @return (Closure(Tenant, User): bool)|null */
    public function trialEmailDoneCheck(string $key): ?Closure
    {
        return $this->trialEmailsDone[$key] ?? null;
    }
}

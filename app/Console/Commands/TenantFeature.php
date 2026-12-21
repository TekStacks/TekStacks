<?php

namespace App\Console\Commands;

use App\Features\FeatureRegistry;
use App\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Overrides one feature for one company, whatever its plan says: comp a
 * feature, or take it away. --clear goes back to the plan.
 */
class TenantFeature extends Command
{
    protected $signature = 'tenant:feature {slug} {feature} {--off} {--clear}';

    protected $description = 'Override a feature for one company (on, --off, or --clear to follow its plan)';

    public function handle(): int
    {
        $tenant = Tenant::where('slug', $this->argument('slug'))->first();
        $feature = app(FeatureRegistry::class)->find($this->argument('feature'));

        if ($tenant === null || $feature === null || $feature->isLimit()) {
            $this->error($tenant === null ? 'No account has that slug.' : 'Switches: '.collect(app(FeatureRegistry::class)->all())->reject->isLimit()->map->value->implode(', '));

            return self::FAILURE;
        }

        $overrides = $tenant->feature_overrides ?? [];

        if ($this->option('clear')) {
            unset($overrides[$feature->value]);
        } else {
            $overrides[$feature->value] = ! $this->option('off');
        }

        $tenant->forceFill(['feature_overrides' => $overrides ?: null])->save();

        $this->info("{$feature->label()} for {$tenant->name}: ".($this->option('clear') ? 'follows the plan' : ($this->option('off') ? 'off' : 'on')).'.');

        return self::SUCCESS;
    }
}

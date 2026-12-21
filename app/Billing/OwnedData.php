<?php

namespace App\Billing;

use App\Features\FeatureKey;
use App\Models\Tenant;
use Closure;

/**
 * What a package's records under one plan feature are, for the warning before a downgrade, the switch off when the
 * plan lacks the feature, the deletion 30 days later (FeatureData) and the account reaper. Registered into
 * OwnedDataRegistry from the package's service provider. Every part is optional.
 *
 * @api
 */
final class OwnedData
{
    /**
     * @param  (Closure(Tenant): array<string, int>)|null  $counts  the company's records, as
     *                                                              "noun => count"; zeros are left out
     * @param  list<string>  $tables  tables with a tenant_id deleted when the feature's records are, deepest first
     * @param  (Closure(Tenant): void)|null  $files  deletes the company's stored files, when the feature's records are
     *                                               deleted and when the account is
     * @param  (Closure(Tenant, array<string, int>): ?string)|null  $line  the warning's line for the lost feature,
     *                                                                     given its counts; null leaves it to the core
     * @param  array<string, string>  $plurals  nouns in $counts whose plural is not the word plus s
     * @param  (Closure(Tenant, array{reason: string}): bool)|null  $switchOff  turns the feature off at once when the
     *                                                                          plan lacks it; true when anything changed
     * @param  (Closure(Tenant, string, Closure(FeatureKey): ?int): ?string)|null  $limitLine  a warning line for a
     *                                                                                         limit a move to another plan would put the company over, or null; given the plan's name and what each limit
     *                                                                                         would be after the move (null is unlimited)
     * @param  (Closure(Tenant): ?Closure)|null  $accountDeleting  runs before the account's rows are deleted; the
     *                                                             closure it returns runs after
     * @param  (Closure(Tenant): void)|null  $setupPurging  deletes what the package's company-created steps made
     *                                                      (CompanyCreatedRegistry), when a sign up never verified is purged; runs as that company
     * @param  (Closure(Tenant, array<string, string>): void)|null  $carryOutChoices  carries out what the company chose for the feature's records before a move to a plan
     *                                                                                without it (record public id => choice), when the move takes effect
     *                                                                                at the renewal (the billing package's ChangePlan::applyPending)
     */
    public function __construct(
        public readonly FeatureKey $feature,
        public readonly ?Closure $counts = null,
        public readonly array $tables = [],
        public readonly ?Closure $files = null,
        public readonly ?Closure $line = null,
        public readonly array $plurals = [],
        public readonly ?Closure $switchOff = null,
        public readonly ?Closure $limitLine = null,
        public readonly ?Closure $accountDeleting = null,
        public readonly ?Closure $setupPurging = null,
        public readonly ?Closure $carryOutChoices = null,
    ) {}

    /** Whether the feature's records are deleted after the grace period. */
    public function purges(): bool
    {
        return $this->tables !== [] || $this->files !== null;
    }
}

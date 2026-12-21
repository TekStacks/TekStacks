<?php

namespace App\Assets;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\Asset;
use App\Models\ChecklistItem;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Final. Closes the open holding with an end snapshot, unlinks the employee
 * and location, records how it went, who took it and whether the drive was wiped, and leaves
 * the asset out of every active count. Nothing can make it active again.
 */
class DisposeAsset
{
    public function __construct(private readonly Custody $custody) {}

    public function __invoke(
        Asset $asset,
        DisposalMethod $method,
        ?Actor $by = null,
        ?string $reference = null,
        ?CarbonInterface $sanitizedAt = null,
        ?string $sanitizationMethod = null,
        ?string $note = null,
        ?int $vendorId = null,
    ): void {
        Authorize::to($by, 'assets.dispose');
        if ($asset->isDisposed()) {
            throw new Conflict('This equipment is already disposed.');
        }

        DB::transaction(function () use ($asset, $method, $by, $reference, $sanitizedAt, $sanitizationMethod, $note, $vendorId) {
            Asset::whereKey($asset->getKey())->lockForUpdate()->first();

            $this->custody->closeOpenHolding($asset->fresh(), $by, $note);

            $asset->setStatusRole(AssetStatus::Disposed);
            $asset->forceFill([
                'location_id' => null,
                'disposed_at' => now(),
                'disposal_method' => $method->value,
                'disposal_reference' => $reference,
                'disposal_vendor_id' => $vendorId,
                // A wipe recorded earlier (the retirement checklist) stands unless the form gave another.
                'data_sanitized_at' => $sanitizedAt ?? $asset->data_sanitized_at,
                'data_sanitization_method' => $sanitizationMethod ?? $asset->data_sanitization_method,
                // The form shows the recorded wipe; only a different date makes the person disposing it the one who wiped it.
                'data_sanitized_by_user_id' => $sanitizedAt !== null && ! $asset->data_sanitized_at?->eq($sanitizedAt) ? Custody::userId($by) : $asset->data_sanitized_by_user_id,
            ])->save();

            // A retirement checklist's last step is the disposal itself.
            ChecklistItem::where('does', 'dispose')->whereNull('done_at')
                ->whereHas('checklist', fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('subject_type', $asset->getMorphClass())->where('subject_id', $asset->getKey())->whereNull('cancelled_at'))
                ->get()->each(function (ChecklistItem $step) use ($by) {
                    $step->forceFill(['done_at' => now(), 'done_by_user_id' => Custody::userId($by)])->save();
                    $step->checklist()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->first()?->settle();
                });

            Audit::record('asset', 'disposed', $asset, array_filter([
                'method' => $method->value,
                'reference' => $reference,
                'note' => $note,
            ]));
        });

        $asset->unsetRelation('currentCustody');
    }
}

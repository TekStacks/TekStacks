<?php

namespace App\Renewals;

use App\Assets\Lifecycle;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\License;
use App\Models\Secret;
use App\Models\Service;
use App\Models\WarrantyContract;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything with a date someone has to act on, read from its record each time: warranty contracts and single
 * warranties ending, end of life, loaners due back, licenses and services expiring. What a viewer gets depends on
 * their permissions and the company's plan.
 */
final class Renewals
{
    public const KINDS = [
        'warranty' => 'Warranties',
        'end_of_life' => 'End of life',
        'loan' => 'Loaners due back',
        'license' => 'Licenses',
        'service' => 'Services',
        'secret' => 'Tokens and certificates',
    ];

    public const COLORS = ['warranty' => 'info', 'end_of_life' => 'gray', 'loan' => 'warning', 'license' => 'success', 'service' => 'primary', 'secret' => 'danger'];

    /** @return list<string> the kinds this user (or API token) can see */
    public static function kindsFor(Actor $user): array
    {
        $tenant = app(Tenancy::class)->tenant();

        return array_values(array_filter(array_keys(self::KINDS), fn (string $kind) => match ($kind) {
            'license' => $user->can('licenses.view') && $tenant->hasFeature(Feature::Licenses),
            'service' => $user->can('services.view') && $tenant->hasFeature(Feature::Services),
            // Vault tokens and certificates with an expiry date: their label and date only.
            'secret' => $user->can('secrets.view') && Vault::on($tenant),
            default => $user->can('assets.view'),
        }));
    }

    /**
     * @param  list<string>  $kinds
     * @return Collection<int, array{date: Carbon, kind: string, title: string, detail: ?string, url: string, renew: ?array{kind: string, id: string}, record: ?Model}>
     */
    public function between(Carbon $from, Carbon $to, Actor $user, array $kinds = []): Collection
    {
        $kinds = array_values(array_intersect($kinds ?: array_keys(self::KINDS), self::kindsFor($user)));
        $range = [$from->toDateString(), $to->toDateString()];
        $entries = collect();

        if (in_array('warranty', $kinds, true)) {
            $entries = $entries->concat(WarrantyContract::query()->with('vendor')->withCount('assets')->whereBetween('ends_at', $range)->get()
                ->map(fn (WarrantyContract $c) => $this->entry($c->ends_at, 'warranty', 'Warranty ends: '.$c->name,
                    trim(($c->vendor?->name ?? '').' · '.trans_choice(':count piece of equipment|:count pieces of equipment', $c->assets_count), ' ·'),
                    route('assets.index', ['filters' => ['warranty_contract_id' => ['value' => $c->public_id]]]), record: $c)));
            $entries = $entries->concat(Asset::query()->active()->with('manufacturer')->whereNull('warranty_contract_id')->whereBetween('warranty_expires_at', $range)->get()
                ->map(fn (Asset $a) => $this->entry($a->warranty_expires_at, 'warranty', 'Warranty ends: '.$a->displayName(), null, route('assets.show', $a), record: $a)));
        }

        if (in_array('end_of_life', $kinds, true)) {
            $sql = app(Lifecycle::class)->endOfLifeSql();
            $entries = $entries->concat(Asset::query()->active()->with('manufacturer')->select('assets.*')->selectRaw("{$sql} AS end_of_life")
                ->whereRaw("{$sql} BETWEEN ? AND ?", $range)->get()
                ->map(fn (Asset $a) => $this->entry(Carbon::parse($a->end_of_life), 'end_of_life', 'End of life: '.$a->displayName(), null, route('assets.show', $a), record: $a)));
        }

        if (in_array('loan', $kinds, true)) {
            $entries = $entries->concat(AssetCustody::query()->with(['asset.manufacturer', 'employee'])->whereNull('ended_at')->whereNotNull('employee_id')
                ->whereBetween('due_back_on', $range)->get()->filter(fn (AssetCustody $c) => $c->asset)
                ->map(fn (AssetCustody $c) => $this->entry($c->due_back_on, 'loan', 'Due back: '.$c->asset->displayName(), $c->employee?->name, route('assets.show', $c->asset), record: $c->asset)));
        }

        if (in_array('license', $kinds, true)) {
            $entries = $entries->concat(License::query()->with('software')->where('status', 'active')->where(fn ($q) => $q->whereNull('term')->orWhere('term', '!=', 'perpetual'))
                ->whereBetween('expires_on', $range)->get()
                ->map(fn (License $l) => $this->entry($l->expires_on, 'license', ($l->auto_renew ? 'Renews: ' : 'Expires: ').$l->label(), $l->seatLine().' seats', route('software.show', $l->software),
                    ['kind' => 'license', 'id' => $l->public_id], $l)));
        }

        if (in_array('service', $kinds, true)) {
            $entries = $entries->concat(Service::query()->with('vendor')->where('status', 'active')->whereBetween('expires_on', $range)->get()
                ->map(fn (Service $s) => $this->entry($s->expires_on, 'service', ($s->auto_renew ? 'Renews: ' : 'Expires: ').$s->name, $s->kindLabel().($s->vendor ? ' · '.$s->vendor->name : ''), route('services.show', $s),
                    ['kind' => 'service', 'id' => $s->public_id], $s)));
        }

        if (in_array('secret', $kinds, true)) {
            $entries = $entries->concat(Secret::query()->whereNotNull('expires_on')->whereBetween('expires_on', $range)->get()
                ->map(fn (Secret $s) => $this->entry($s->expires_on, 'secret', 'Expires: '.$s->label, $s->kindLabel(), route('vault.index', ['tableSearch' => $s->label]))));
        }

        return $entries->sortBy(fn (array $e) => $e['date']->toDateString().$e['title'])->values();
    }

    /**
     * What needs someone from today to $days ahead, and what is overdue: a loaner, license or service whose date passed
     * in the last 30 days still needs handling; a warranty or end of life that already passed does not. The calendar's
     * "Next 30 days" panel and its "Next 90 days" list both read this, so they always agree.
     *
     * @param  list<string>  $kinds
     */
    public function upcoming(int $days, Actor $user, array $kinds = []): Collection
    {
        return $this->between(today()->subDays(30), today()->addDays($days), $user, $kinds)
            ->reject(fn (array $e) => $e['date']->lt(today()) && in_array($e['kind'], ['warranty', 'end_of_life'], true))
            ->values();
    }

    /**
     * @param  ?array{kind: string, id: string}  $renew
     * @return array{date: Carbon, kind: string, title: string, detail: ?string, url: string, renew: ?array{kind: string, id: string}, record: ?Model}
     */
    private function entry(Carbon $date, string $kind, string $title, ?string $detail, string $url, ?array $renew = null, ?Model $record = null): array
    {
        return ['date' => $date->copy()->startOfDay(), 'kind' => $kind, 'title' => $title, 'detail' => $detail ?: null, 'url' => $url, 'renew' => $renew, 'record' => $record];
    }
}

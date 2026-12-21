<?php

namespace App\Assets;

use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Equipment that should have come back and has not: held by someone who has left, a loan past its
 * due date, or on an open offboarding checklist with its collect step unticked.
 */
final class Unreturned
{
    public const REASONS = ['left' => 'They have left', 'overdue' => 'Loaner overdue', 'offboarding' => 'Being offboarded'];

    /** @param  list<string>  $reasons  limit to these; empty means any */
    public static function query(array $reasons = []): Builder
    {
        $reasons = $reasons ?: array_keys(self::REASONS);

        return Asset::query()->active()->where(function (Builder $query) use ($reasons) {
            foreach ($reasons as $reason) {
                $query->orWhereIn('assets.id', self::assetIds($reason));
            }
        });
    }

    private static function assetIds(string $reason): \Illuminate\Database\Query\Builder
    {
        $open = DB::table('asset_custody')->select('asset_custody.asset_id')->whereNull('asset_custody.ended_at')->whereNotNull('asset_custody.employee_id');

        return match ($reason) {
            'left' => $open->join('employees', 'employees.id', '=', 'asset_custody.employee_id')->where('employees.account_enabled', false),
            'overdue' => $open->where('asset_custody.due_back_on', '<', AssetCustody::today()),
            'offboarding' => DB::table('checklist_items')->select('checklist_items.asset_id')
                ->join('checklists', 'checklists.id', '=', 'checklist_items.checklist_id')
                ->whereNotNull('checklist_items.asset_id')->whereNull('checklist_items.done_at')
                ->whereNull('checklists.completed_at')->whereNull('checklists.cancelled_at'),
        };
    }

    /** @return list<string> Why this one is listed, as REASONS keys. */
    public static function reasons(Asset $asset): array
    {
        $custody = $asset->currentCustody;

        return array_keys(array_filter([
            'left' => $custody?->employee && ! $custody->employee->account_enabled,
            'overdue' => $custody?->isOverdue() ?? false,
            'offboarding' => ChecklistItem::where('asset_id', $asset->getKey())->whereNull('done_at')
                ->whereHas('checklist', fn ($q) => $q->whereNull('completed_at')->whereNull('cancelled_at'))->exists(),
        ]));
    }

    /** The open offboarding checklist collecting it, for a link. */
    public static function checklist(Asset $asset): ?Checklist
    {
        return ChecklistItem::where('asset_id', $asset->getKey())->whereNull('done_at')
            ->whereHas('checklist', fn ($q) => $q->whereNull('completed_at')->whereNull('cancelled_at'))
            ->with('checklist')->latest('id')->first()?->checklist;
    }
}

<?php

namespace App\Models;

use App\Audit\Audited;
use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Steps being worked for an employee or a piece of equipment, copied from a template when it started.
 * Done once every step is ticked; never deleted, only canceled.
 */
class Checklist extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'chk';

    public const STATES = ['open' => 'Open', 'done' => 'Done', 'cancelled' => 'Canceled'];

    protected $fillable = ['name', 'due_on', 'assigned_to_user_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<ChecklistTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<ChecklistItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('position');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }

    /** @return BelongsTo<ApiToken, $this> the company API token that started it, when no user did */
    public function startedByToken(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'started_by_api_token_id');
    }

    /** Who started it, in words: the user's name, the token's ("API token RMM sync"), or null for the system. */
    public function starterName(): ?string
    {
        return $this->starter?->name ?? $this->startedByToken?->label();
    }

    /**
     * A checklist for $subject from $template: its steps, and with collect_equipment a step for each
     * piece of equipment the employee holds now. $by is the user or API token that started it, or null for the system.
     */
    public static function start(ChecklistTemplate $template, Model $subject, ?Actor $by, ?string $dueOn = null, ?int $assigneeId = null): self
    {
        $checklist = new self(['name' => $template->name, 'due_on' => $dueOn, 'assigned_to_user_id' => $assigneeId]);
        $checklist->template()->associate($template);
        $checklist->subject()->associate($subject);
        $checklist->organization_id = $subject->getAttribute('organization_id');
        $checklist->started_by_user_id = $by instanceof User ? $by->getKey() : null;
        $checklist->started_by_api_token_id = $by instanceof ApiToken ? $by->getKey() : null;
        $checklist->save();

        $steps = collect($template->steps ?? [])->map(fn (array $step) => ['title' => $step['title'], 'details' => $step['details'] ?? null, 'asset_id' => null,
            'does' => $subject instanceof Asset && array_key_exists($step['does'] ?? '', ChecklistTemplate::STEP_EFFECTS) ? $step['does'] : null]);
        if ($template->collect_equipment && $subject instanceof Employee) {
            $held = AssetCustody::where('employee_id', $subject->getKey())->whereNull('ended_at')->with('asset.manufacturer')->get()
                ->map(fn (AssetCustody $custody) => ['title' => 'Collect '.$custody->asset->displayName(), 'details' => filled($custody->accessories) ? 'With '.implode(', ', $custody->accessories).'.' : null, 'asset_id' => $custody->asset_id]);
            // License seats to take back, when the plan has software and licenses.
            if (app(Tenancy::class)->tenant()->hasFeature(Feature::Licenses)) {
                $held = $held->concat(LicenseSeat::where('employee_id', $subject->getKey())
                    ->with(['license' => fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class]), 'license.software' => fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])])->get()
                    ->filter(fn (LicenseSeat $seat) => $seat->license?->status === 'active')
                    ->map(fn (LicenseSeat $seat) => ['title' => 'Take back their '.$seat->license->label().' seat', 'details' => 'Remove it in TekStacks once it is free.', 'asset_id' => null]));
            }
            // Collecting comes before wiping what came back, so it goes ahead of the last two steps when there are
            // more.
            $at = max(0, $steps->count() - 2);
            $steps = $steps->slice(0, $at)->concat($held)->concat($steps->slice($at));
        }

        foreach ($steps->values() as $position => $step) {
            $checklist->items()->create([...$step, 'position' => $position]);
        }

        return $checklist;
    }

    public function state(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->completed_at !== null => 'done',
            default => 'open',
        };
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at')->whereNull('cancelled_at');
    }

    public function scopeInState(Builder $query, string $state): void
    {
        match ($state) {
            'open' => $query->open(),
            'done' => $query->whereNotNull('completed_at')->whereNull('cancelled_at'),
            'cancelled' => $query->whereNotNull('cancelled_at'),
            default => null,
        };
    }

    /** Done when every step is ticked, open again when one is unticked. */
    public function settle(): void
    {
        if ($this->cancelled_at !== null) {
            return;
        }
        $left = $this->items()->whereNull('done_at')->exists();
        $hasSteps = $this->items()->exists();
        $this->forceFill(['completed_at' => ! $left && $hasSteps ? ($this->completed_at ?? now()) : null])->save();
    }

    /** "7 of 12". Expects items_count and done_count when listed. */
    public function progressLine(): string
    {
        $total = $this->items_count ?? $this->items->count();
        $done = $this->done_count ?? $this->items->whereNotNull('done_at')->count();

        return "{$done} of {$total}";
    }

    public function isOverdue(): bool
    {
        return $this->state() === 'open' && $this->due_on !== null && $this->due_on->lt(today(app(Tenancy::class)->tenant()->timezone ?: 'UTC'));
    }

    /** The employee's name or the equipment's tag and model. */
    public function subjectName(): ?string
    {
        return match (true) {
            $this->subject instanceof Employee => $this->subject->name,
            $this->subject instanceof Asset => $this->subject->displayName(),
            default => null,
        };
    }

    public function subjectUrl(): ?string
    {
        return match (true) {
            $this->subject instanceof Employee => route('employees.show', $this->subject),
            $this->subject instanceof Asset => route('assets.show', $this->subject),
            default => null,
        };
    }
}

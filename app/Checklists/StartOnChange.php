<?php

namespace App\Checklists;

use App\Features\Feature;
use App\Http\Resources\ActorResolver;
use App\Models\Checklist;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;

/**
 * Checklists started for an employee. With the company's automation on in Settings: onboarding when a directory sync
 * adds someone (new in the directory is assumed to be a new hire), offboarding when anyone is marked as left, by hand
 * or by a sync. Adding an employee by hand has its own Start onboarding toggle instead. Never starts a second open one
 * from the same template.
 */
final class StartOnChange
{
    /**
     * @param  'onboard'|'offboard'  $trigger
     * @param  bool  $chosen  asked for on the form, so the company setting does not apply
     */
    public function __invoke(Employee $employee, string $trigger, bool $chosen = false): ?Checklist
    {
        $tenancy = app(Tenancy::class);
        if (! $tenancy->initialized() || ! $tenancy->tenant()->hasFeature(Feature::Checklists)) {
            return null;
        }

        $settings = $tenancy->tenant()->settings ?? [];
        if (! $chosen && ! ($settings["{$trigger}_auto"] ?? false)) {
            return null;
        }

        $offered = fn () => ChecklistTemplate::offeredFor('employee', $employee->organization_id);
        $template = $offered()->whereKey($settings["{$trigger}_template_id"] ?? 0)->first()
            ?? $offered()->where('collect_equipment', $trigger === 'offboard')->first();
        if (! $template) {
            return null;
        }

        $open = Checklist::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereMorphedTo('subject', $employee)->where('template_id', $template->id)
            ->whereNull('completed_at')->whereNull('cancelled_at')->exists();
        if ($open) {
            return null;
        }

        $assignee = User::whereKey($settings["{$trigger}_assignee_id"] ?? 0)->whereNull('deactivated_at')->value('id');

        // Whoever made the change: the signed in user, the API token on an API request, or nobody for a sync.
        return Checklist::start($template, $employee, app(ActorResolver::class)->actor(request()), null, $assignee);
    }
}

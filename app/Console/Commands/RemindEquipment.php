<?php

namespace App\Console\Commands;

use App\Mail\MailSwitch;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Assets\EquipmentDatesReminder;
use App\Renewals\Renewals;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Warranty and end of life reminders: for companies with renewal reminders on, each person who asked for them on the
 * Renewals page gets one email listing what is a reminder day away, read the same way the calendar reads it, so it
 * shows only what they can see there, for every client.
 */
class RemindEquipment extends Command
{
    protected $signature = 'equipment:remind';

    protected $description = 'Email the people who asked about warranties and end of life a reminder day away';

    public function getDescription(): string
    {
        return MailSwitch::off() ? 'Remind the people who asked about warranties and end of life a reminder day away, in their Inbox' : parent::getDescription();
    }

    public function handle(Tenancy $tenancy, Renewals $renewals): int
    {
        $sent = 0;
        $tenants = Tenant::query()->whereIn('id', User::withoutGlobalScope(TenantScope::class)->where('equipment_reminders', true)->select('tenant_id'))->get()
            ->filter(fn (Tenant $tenant) => (bool) ($tenant->settings['service_reminders'] ?? false));

        foreach ($tenants as $tenant) {
            $tenancy->run($tenant, function () use ($tenant, $tenancy, $renewals, &$sent) {
                $tenancy->useAllOrganizations();
                $days = $tenant->settings['service_reminder_days'] ?? Service::DEFAULT_REMINDER_DAYS;

                User::where('equipment_reminders', true)->get()->filter->isActive()->each(function (User $user) use ($tenant, $renewals, $days, &$sent) {
                    $entries = collect($days)->flatMap(function (int $d) use ($renewals, $user) {
                        $date = Carbon::today()->addDays($d);

                        return $renewals->between($date, $date->copy(), $user, ['warranty', 'end_of_life']);
                    })->sortBy('date')->values();

                    // Once a day, even if the schedule runs twice: the update claims today in the database, so only one
                    // run changes the row, and a flushed or unreachable cache cannot let a second one through.
                    if ($entries->isNotEmpty() && User::whereKey($user->getKey())
                        ->where(fn ($q) => $q->whereNull('equipment_reminded_on')->orWhere('equipment_reminded_on', '<', today()->toDateString()))
                        ->update(['equipment_reminded_on' => today()->toDateString()]) === 1) {
                        $user->notify(new EquipmentDatesReminder($entries, $tenant));
                        $sent++;
                    }
                });
            });
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}

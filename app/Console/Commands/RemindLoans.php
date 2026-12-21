<?php

namespace App\Console\Commands;

use App\Models\AssetCustody;
use App\Models\Tenant;
use App\Notifications\Assets\LoanReminder;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Loan reminders, for companies that turned them on: the day before a loan is due, the day after it
 * was due, and every week while it stays out. The borrower and whoever lent it are both emailed.
 */
class RemindLoans extends Command
{
    protected $signature = 'loans:remind';

    protected $description = 'Email borrowers and lenders about loaners due back tomorrow or overdue';

    /** Days overdue that send a reminder: the first, then weekly. */
    public static function isReminderDay(Carbon $due, string $today): bool
    {
        $days = (int) $due->diffInDays(Carbon::parse($today), false);

        return $days === -1 || ($days >= 1 && ($days - 1) % 7 === 0);
    }

    public function handle(Tenancy $tenancy): int
    {
        $sent = 0;
        $tenants = Tenant::query()->whereIn('id', AssetCustody::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->whereNull('ended_at')->whereNotNull('due_back_on')->select('tenant_id'))->get()
            ->filter(fn (Tenant $tenant) => (bool) ($tenant->settings['loan_reminders'] ?? false));

        foreach ($tenants as $tenant) {
            $tenancy->run($tenant, function () use ($tenant, &$sent) {
                $today = AssetCustody::today();

                AssetCustody::withoutGlobalScope(OrganizationScope::class)->with(['asset.manufacturer', 'employee', 'startedBy'])
                    ->whereNull('ended_at')->whereNotNull('employee_id')->whereNotNull('due_back_on')
                    ->where('due_back_on', '<=', Carbon::parse($today)->addDay()->toDateString())
                    ->where(fn ($q) => $q->whereNull('loan_reminded_on')->orWhere('loan_reminded_on', '<', $today))
                    ->each(function (AssetCustody $custody) use ($tenant, $today, &$sent) {
                        if (! self::isReminderDay($custody->due_back_on, $today)) {
                            return;
                        }
                        if ($custody->employee?->email) {
                            Notification::route('mail', [$custody->employee->email => $custody->employee->name])
                                ->notify(new LoanReminder($custody, $tenant, toBorrower: true));
                            $sent++;
                        }
                        if ($custody->startedBy?->isActive()) {
                            $custody->startedBy->notify(new LoanReminder($custody, $tenant, toBorrower: false));
                            $sent++;
                        }
                        $custody->forceFill(['loan_reminded_on' => $today])->saveQuietly();
                    });
            });
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}

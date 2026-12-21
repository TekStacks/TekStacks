<?php

namespace App\Licenses;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\VirtualMachine;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Facades\Validator;

/**
 * Giving out and taking back license seats, from the software page and from an employee's, equipment's or virtual
 * machine's page alike. Each needs licenses.manage and the plan's licenses.
 */
final class Seats
{
    /**
     * Gives a seat to someone current, or to equipment that is not disposed or a virtual machine that is not
     * decommissioned, in the license's client. A per device license goes to equipment or virtual machines, the others
     * to employees. Going over the seats owned is allowed; the screens warn.
     */
    public function give(?Actor $actor, License $license, Asset|Employee|VirtualMachine $holder, ?string $note = null): LicenseSeat
    {
        Authorize::to($actor, 'licenses.manage', Feature::Licenses);
        $note = filled($note) ? trim($note) : null;
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:255']])->validate();

        $device = $license->seatsFor() === 'asset';
        $column = self::column($holder);
        match (true) {
            $device === ($holder instanceof Employee) => throw new Conflict($device ? 'Seats of this license go to equipment.' : 'Seats of this license go to employees.'),
            (int) $holder->organization_id !== (int) $license->organization_id => throw new Conflict('Seats go to people and equipment of the license\'s own client.'),
            $holder instanceof Employee && ! $holder->account_enabled => throw new Conflict('Someone who has left cannot be given a seat.'),
            $holder instanceof Asset && $holder->isDisposed() => throw new Conflict('Disposed equipment cannot be given a seat.'),
            $holder instanceof VirtualMachine && $holder->isDecommissioned() => throw new Conflict('A decommissioned virtual machine cannot be given a seat.'),
            $license->assignments()->where($column, $holder->getKey())->exists() => throw new Conflict('They already have a seat.'),
            default => null,
        };

        return $license->assignments()->create([$column => $holder->getKey(), 'assigned_on' => now()->toDateString(), 'note' => $note]);
    }

    /** The seat column that names this kind of holder. */
    public static function column(Asset|Employee|VirtualMachine $holder): string
    {
        return match (true) {
            $holder instanceof Employee => 'employee_id',
            $holder instanceof VirtualMachine => 'virtual_machine_id',
            default => 'asset_id',
        };
    }

    public function takeBack(?Actor $actor, LicenseSeat $seat): void
    {
        Authorize::to($actor, 'licenses.manage', Feature::Licenses);

        $seat->delete();
    }
}

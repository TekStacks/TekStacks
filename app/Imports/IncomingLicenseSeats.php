<?php

namespace App\Imports;

use App\Licenses\Seats;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Software;
use App\Models\VirtualMachine;
use App\Tenancy\OrganizationScope;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * License seats as a row carries them: their license by its software and name (the name may be left out when the
 * software has one license), and who holds the seat: an employee by email, or for a per machine license equipment by
 * serial number or asset tag, or a virtual machine by name. A seat is matched by its license and holder together, and
 * is only ever added: a seat already given is left as it is. Nothing a seat names is proposed, so one naming a license
 * or holder not recorded waits with the reason until it is.
 */
final class IncomingLicenseSeats extends IncomingRecords
{
    /**
     * The company's software by name, for the field naming a seat's software, or null for any other field.
     *
     * @return array<string, string>|null
     */
    public static function options(string $field): ?array
    {
        return $field === 'software' ? (Software::query()->orderBy('name')->pluck('name', 'name')->all() ?: null) : null;
    }

    /**
     * The source's own id for the seat a row names, by its license and holder together.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function sourceIds(array $values): array
    {
        return isset($values['software'], $values['holder']) ? ['holder' => "seat:{$values['software']}/".($values['license'] ?? '')."/{$values['holder']}"] : [];
    }

    /**
     * The seat of the row's license that its holder already has, and the field it matched on.
     *
     * @param  array<string, string>  $values
     * @return array{0: ?LicenseSeat, 1: ?string}
     */
    public static function matching(array $values): array
    {
        $license = self::license($values, $reason);
        $holder = $license === null || ! isset($values['holder']) ? null : self::holder($license, $values['holder'], $reason);
        $seat = $holder === null ? null : $license->assignments()->where(Seats::column($holder), $holder->getKey())->first();

        return [$seat, $seat === null ? null : 'holder'];
    }

    /** The seat with the key, of a license of the company, or null. */
    public static function find(int $tenantId, int $id): ?LicenseSeat
    {
        return LicenseSeat::query()->whereKey($id)->whereHas('license', fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('tenant_id', $tenantId))->first();
    }

    /**
     * A row's values as the seat write class takes them: its license and holder by their keys.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException when the license or holder is not recorded, or the license cannot be told
     */
    public static function toWrite(array $values, ?Model $record): array
    {
        $license = self::license($values, $reason) ?? throw ValidationException::withMessages(['license' => $reason]);
        $holder = self::holder($license, (string) ($values['holder'] ?? ''), $reason) ?? throw ValidationException::withMessages(['holder' => $reason]);

        return ['license_id' => $license->getKey(), Seats::column($holder) => $holder->getKey(), 'note' => $values['note'] ?? null];
    }

    /**
     * The license a row names: the software's license with the row's name, or its only license when the row names none.
     *
     * @param  array<string, ?string>  $values
     * @param  string|null  $reason  set to why there is none
     */
    private static function license(array $values, ?string &$reason = null): ?License
    {
        $name = (string) ($values['software'] ?? '');
        $software = Software::query()->where('name', $name)->first();
        if ($software === null) {
            $reason = "The software \"{$name}\" is not recorded yet. Add or import it and its license, then apply this again.";

            return null;
        }
        if (filled($values['license'] ?? null)) {
            $reason = "{$software->name} has no license named \"{$values['license']}\". Add or import it, then apply this again.";

            return $software->licenses()->where('name', $values['license'])->first();
        }
        $licenses = $software->licenses()->limit(2)->get();
        $reason = $licenses->isEmpty() ? "{$software->name} has no license yet. Add or import one, then apply this again."
            : "{$software->name} has several licenses. Name the license in a License column, and import the row again.";

        return $licenses->count() === 1 ? $licenses->first() : null;
    }

    /**
     * Who a row names to hold a seat of the license: an employee by email, or for a per machine license equipment by
     * serial number, then asset tag, else a virtual machine by name.
     *
     * @param  string|null  $reason  set to why there is none
     */
    private static function holder(License $license, string $holder, ?string &$reason = null): Asset|Employee|VirtualMachine|null
    {
        if ($license->seatsFor() === 'employee') {
            $reason = "No employee has the email \"{$holder}\". Add or import them, then apply this again.";

            return Employee::query()->where('email', mb_strtolower($holder))->first();
        }
        $reason = "No equipment has the serial number or asset tag \"{$holder}\", and no virtual machine has it as its name. Add or import it, then apply this again.";

        return self::equipmentBySerialOrTag($holder) ?? VirtualMachine::query()->where('name', $holder)->first();
    }
}

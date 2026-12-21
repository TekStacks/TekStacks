<?php

namespace App\Actions\Users;

use App\Auth\Actor;
use App\Auth\PlatformStaff;
use App\Models\User;
use App\Writes\Authorize;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Who an admin may change on the Users page: anyone in the company, other
 * Admins included, but themselves, who use their own Security page. There is no owner.
 */
trait ManagesOtherUsers
{
    protected function ensureMayManage(?Actor $by, User $user): void
    {
        self::authorizeBy($by, $user);
        if ($by instanceof User && $user->is($by)) {
            throw ValidationException::withMessages(['user' => 'Change your own account from your Security page.']);
        }
    }

    /**
     * Someone in the company needs users.manage and changes only their own company's people. TekStacks staff
     * (PlatformStaff, signed in on the admin host) are checked by the admin side, never by a company permission; null
     * is the system. No other actor manages people.
     */
    protected static function authorizeBy(?Actor $by, ?User $user = null): void
    {
        if ($by === null || $by instanceof PlatformStaff) {
            return;
        }
        if (! $by instanceof User) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
        Authorize::to($by, 'users.manage');
        if ($user !== null && (int) $user->tenant_id !== (int) $by->tenant_id) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }
}

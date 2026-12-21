<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\User;
use App\Tenancy\TenantScope;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Frees a deactivated user's email for someone else, at once: it becomes `<local>.left-<yyyymmdd>@<domain>`, dated in
 * the company's time zone, and the original is kept as their former email. No link or mail is sent, since nobody reads
 * the old mailbox. An active or invited user's email changes only through the confirmed change. Needs users.manage.
 */
class ReleaseEmail
{
    use ManagesOtherUsers;

    public function __invoke(?Actor $by, User $user): void
    {
        self::authorizeBy($by, $user);
        if ($user->isActive()) {
            throw ValidationException::withMessages(['user' => 'Only a deactivated user\'s email can be released.']);
        }
        if ($user->former_email !== null) {
            throw ValidationException::withMessages(['user' => 'Their email is already released.']);
        }

        $old = $user->email;
        $new = $this->placeholder($user);
        $user->forceFill(['email' => $new, 'former_email' => $old])->save();
        Audit::record('user', 'email_released', $user, ['email' => $old.' to '.$new]);
    }

    /** The first free `<local>.left-<date>[-n]@<domain>` in the user's company. */
    private function placeholder(User $user): string
    {
        $local = Str::beforeLast($user->email, '@');
        $domain = Str::afterLast($user->email, '@');
        $base = $local.'.left-'.now()->setTimezone($user->tenant?->timezone ?: 'UTC')->format('Ymd');

        for ($n = 1; ; $n++) {
            $candidate = Str::lower($base.($n > 1 ? '-'.$n : '').'@'.$domain);
            if (! User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->where('email', $candidate)->exists()) {
                return $candidate;
            }
        }
    }
}

<?php

namespace App\Actions\Users;

use App\Actions\Fortify\PasswordValidationRules;
use App\Auth\RoleManager;
use App\Features\CompanyLimits;
use App\Mail\MailSwitch;
use App\Models\User;
use App\Notifications\UserInvited;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Adds a user to the current tenant with a role and emails them a link to
 * set their password. Until they do, they cannot sign in. Needs users.manage. With mail off nothing is mailed: the
 * caller makes a join link to show (MakeInvitationLink).
 *
 * With a password (user:create, the system acting on the server) the user starts verified, signs in at once and
 * is mailed nothing.
 */
class InviteUser
{
    use ManagesOtherUsers;
    use PasswordValidationRules;

    public function __invoke(?User $invitedBy, string $name, string $email, string $role, ?string $password = null, bool $notify = true): User
    {
        self::authorizeBy($invitedBy);
        $email = Str::lower(trim($email));
        Validator::make(['name' => trim($name), 'email' => $email, 'role' => $role, 'password' => $password], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(app(RoleManager::class)->roles(app(Tenancy::class)->tenant())->pluck('name')->all())],
            'password' => $invitedBy === null ? array_values(array_filter($this->passwordRules(), fn ($rule) => $rule !== 'confirmed')) : ['prohibited'],
        ])->validate();

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Someone with that email is already a user here.']);
        }

        if ($tenant = $invitedBy?->tenant ?? app(Tenancy::class)->tenant()) {
            app(CompanyLimits::class)->assertCanAddUser($tenant);
        }

        $user = DB::transaction(function () use ($invitedBy, $name, $email, $role, $password) {
            $user = new User(['name' => trim($name), 'email' => $email, 'password' => $password]);
            $user->invited_by_user_id = $invitedBy?->getKey();
            if ($password !== null) {
                $user->email_verified_at = now();
            }
            $user->save();
            $user->assignRole($role);

            return $user;
        });

        // With mail off the caller shows a join link instead (MakeInvitationLink).
        if ($notify && $invitedBy !== null && MailSwitch::on()) {
            $user->notify(new UserInvited($invitedBy));
        }

        return $user;
    }
}

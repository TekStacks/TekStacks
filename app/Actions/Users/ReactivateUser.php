<?php

namespace App\Actions\Users;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Events\UserReactivated;
use App\Features\CompanyLimits;
use App\Models\User;
use App\Tenancy\TenantScope;
use Illuminate\Validation\ValidationException;

/**
 * Lets a deactivated user sign in again, within the plan's user limit. Needs users.manage. A released user can be given
 * their former email back, when nobody else in the company holds it. $options are the values of the fields packages add
 * to the Reactivate modal (Slot::Reactivate); they reach the packages through UserReactivated, once the person is active.
 */
class ReactivateUser
{
    use ManagesOtherUsers;

    /** @param  array<string, mixed>  $options */
    public function __invoke(?Actor $by, User $user, bool $giveBackEmail = false, array $options = []): void
    {
        self::authorizeBy($by, $user);
        if ($giveBackEmail && $user->former_email === null) {
            throw ValidationException::withMessages(['user' => 'They have no former email to give back.']);
        }
        if ($giveBackEmail && ($holder = self::formerEmailHolder($user)) !== null) {
            throw ValidationException::withMessages(['user' => "{$user->former_email} now belongs to {$holder->name}, so it cannot be given back."]);
        }
        if ($user->tenant !== null) {
            app(CompanyLimits::class)->assertCanAddUser($user->tenant);
        }

        $placeholder = $user->email;
        $former = $user->former_email;

        $user->forceFill(array_merge(
            ['deactivated_at' => null],
            $giveBackEmail ? ['email' => $former, 'former_email' => null] : [],
        ))->save();

        if ($giveBackEmail) {
            Audit::record('user', 'email_given_back', $user, ['email' => $placeholder.' to '.$former]);
        }
        UserReactivated::dispatch($user, $by, $options);
    }

    /** Whoever else in the company now has a released user's former email, if anyone. */
    public static function formerEmailHolder(User $user): ?User
    {
        if ($user->former_email === null) {
            return null;
        }

        return User::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)
            ->where('email', $user->former_email)->whereKeyNot($user->getKey())->first();
    }
}

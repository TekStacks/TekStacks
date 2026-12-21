<?php

namespace App\Actions\Users;

use App\Auth\Actor;
use App\Auth\Permissions;
use App\Auth\RoleManager;
use App\Auth\SignIn\LinkedAdmins;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One role per user. The last active Admin always stays Admin, and so does the last Admin linked to the company's
 * only way in, so a company can never lock itself out of its own settings. Needs users.manage.
 */
class ChangeUserRole
{
    use ManagesOtherUsers;

    public function __invoke(?Actor $by, User $user, string $role): void
    {
        self::authorizeBy($by, $user);
        Validator::make(['role' => $role], ['role' => ['required', Rule::in(app(RoleManager::class)->roles(app(Tenancy::class)->tenant())->pluck('name')->all())]])->validate();
        if ($role !== Permissions::ADMIN && $user->isLastActiveAdmin()) {
            throw ValidationException::withMessages(['role' => 'The company needs at least one active Admin. Make someone else an Admin first.']);
        }
        if ($role !== Permissions::ADMIN && $only = LinkedAdmins::lastFor($user)) {
            throw ValidationException::withMessages(['role' => LinkedAdmins::refusal($only)]);
        }

        $user->syncRoles([$role]);
    }
}

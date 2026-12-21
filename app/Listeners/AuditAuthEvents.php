<?php

namespace App\Listeners;

use App\Audit\Audit;
use App\Auth\PlatformStaff;
use App\Auth\SignIn\SignInGate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Events\Dispatcher;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

/**
 * Sign in, sign out, failed sign in, password reset, email verification and
 * role changes, each as an audit entry. A failed sign in records the email that was tried,
 * never the password.
 */
class AuditAuthEvents
{
    public function login(Login $event): void
    {
        if ($event->user instanceof User || $event->user instanceof PlatformStaff) {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
        }

        // How the sign in was made, when it went through the sign in gate.
        Audit::record('auth', 'login', $event->user, array_filter([
            'guard' => $event->guard,
            'method' => request()->attributes->get(SignInGate::METHOD_ATTRIBUTE),
            'second_step' => request()->attributes->get(SignInGate::SECOND_STEP_ATTRIBUTE),
        ]));
    }

    public function logout(Logout $event): void
    {
        Audit::record('auth', 'logout', $event->user);
    }

    public function failed(Failed $event): void
    {
        Audit::record('auth', 'login_failed', $event->user, ['email' => $event->credentials['email'] ?? null]);
    }

    public function passwordReset(PasswordReset $event): void
    {
        Audit::record('auth', 'password_reset', $event->user);
    }

    public function verified(Verified $event): void
    {
        Audit::record('auth', 'email_verified', $event->user);
    }

    public function roleAttached(RoleAttachedEvent $event): void
    {
        Audit::record('user', 'role_assigned', $event->model, ['roles' => $this->roleNames($event->rolesOrIds)]);
    }

    public function roleDetached(RoleDetachedEvent $event): void
    {
        Audit::record('user', 'role_removed', $event->model, ['roles' => $this->roleNames($event->rolesOrIds)]);
    }

    /** @return list<string> */
    private function roleNames(mixed $rolesOrIds): array
    {
        return collect(is_iterable($rolesOrIds) ? $rolesOrIds : [$rolesOrIds])
            ->map(fn ($role) => $role instanceof Role ? $role->name : Role::find($role)?->name)
            ->filter()->values()->all();
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Logout::class => 'logout',
            Failed::class => 'failed',
            PasswordReset::class => 'passwordReset',
            Verified::class => 'verified',
            RoleAttachedEvent::class => 'roleAttached',
            RoleDetachedEvent::class => 'roleDetached',
        ];
    }
}

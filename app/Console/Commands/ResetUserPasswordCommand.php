<?php

namespace App\Console\Commands;

use App\Install\DockerStack;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\CompletePasswordReset;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Sets a user's password from the server, with mail on or off: the recovery path for the last Admin. The same write as
 * the emailed reset, so other sessions end and the audit entry is written, and any emailed link dies.
 */
class ResetUserPasswordCommand extends Command
{
    public const SIGNATURE = 'user:reset-password';

    protected $signature = self::SIGNATURE.' {email? : The email the user signs in with}';

    protected $description = 'Set a new password for a user of the one company, signing out their other sessions';

    public static function commandLine(): string
    {
        return (DockerStack::running() ? 'docker compose exec app artisan ' : 'php artisan ').self::SIGNATURE;
    }

    public function handle(ResetsUserPasswords $reset, CompletePasswordReset $complete): int
    {
        if (Tenant::query()->count() !== 1) {
            $this->error('user:reset-password resets passwords in the one company of a single company install.');

            return self::FAILURE;
        }
        $tenant = Tenant::query()->sole();

        return app(Tenancy::class)->run($tenant, function () use ($tenant, $reset, $complete) {
            $email = (string) ($this->argument('email') ?: $this->ask('Email'));
            $user = User::query()->where('email', mb_strtolower(trim($email)))->first();
            if (! $user) {
                $this->error('Nobody with that email is a user here.');

                return self::FAILURE;
            }

            try {
                $reset->reset($user, [
                    'password' => (string) $this->secret('New password'),
                    'password_confirmation' => (string) $this->secret('Confirm the new password'),
                ]);
            } catch (ValidationException $e) {
                foreach ($e->validator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }
            $complete(Auth::guard('web'), $user);
            Password::broker()->getRepository()->delete($user);

            $this->info("{$user->email} can sign in at ".$tenant->route('login'));

            return self::SUCCESS;
        });
    }
}

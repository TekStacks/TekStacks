<?php

namespace App\Console\Commands;

use App\Actions\Users\InviteUser;
use App\Models\Tenant;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Adds a user to the one company from the server, verified, so they sign in at once with no mail. */
class CreateUser extends Command
{
    protected $signature = 'user:create {--name=} {--email=} {--role=}';

    protected $description = 'Add a user to the one company, who signs in at once with the password given';

    public function handle(InviteUser $invite): int
    {
        if (Tenant::query()->count() !== 1) {
            $this->error('user:create adds people to the one company of a single company install. Make it first with company:create.');

            return self::FAILURE;
        }
        $tenant = Tenant::query()->sole();

        try {
            $user = app(Tenancy::class)->run($tenant, fn () => $invite(
                null,
                (string) ($this->option('name') ?: $this->ask('Name')),
                (string) ($this->option('email') ?: $this->ask('Email')),
                (string) ($this->option('role') ?: $this->ask('Role')),
                (string) $this->secret('Password'),
            ));
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info("{$user->email} can sign in at ".$tenant->route('login'));

        return self::SUCCESS;
    }
}

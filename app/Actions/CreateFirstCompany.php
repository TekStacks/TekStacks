<?php

namespace App\Actions;

use App\Actions\Fortify\PasswordValidationRules;
use App\Features\Feature;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use App\Vault\VaultCrypto;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The one company of a single tenant install and its first Admin, who adds everyone else: there is no sign up. Made
 * through CreateTenant, verified, so the Admin signs in at once. Its Vault is on from the start with the server's key,
 * when the server has one, and renewal reminders are on with the default days. Refuses once any company exists.
 */
class CreateFirstCompany
{
    use PasswordValidationRules;

    public function __construct(private readonly CreateTenant $createTenant) {}

    /**
     * @param  array{company: string, name: string, email: string, password: string, timezone?: ?string}  $input
     *
     * @throws ValidationException
     */
    public function __invoke(array $input): User
    {
        $input = $this->validate($input);

        $admin = ($this->createTenant)([
            'company' => $input['company'],
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'subdomain' => Str::limit(Str::slug($input['company']), 30, '') ?: 'company',
            'timezone' => $input['timezone'],
            'verified' => true,
        ]);

        $tenant = $admin->tenant;
        $tenant->forceFill(['settings' => [...($tenant->settings ?? []), 'service_reminders' => true, 'service_reminder_days' => Service::DEFAULT_REMINDER_DAYS]])->save();
        app(Tenancy::class)->run($tenant, function () use ($admin, $tenant) {
            if ($tenant->hasFeature(Feature::Vault) && app(VaultCrypto::class)->available()) {
                app(Vault::class)->turnOn($admin, $tenant, $admin, Vault::TEKSTACKS);
            }
        });

        return $admin;
    }

    /**
     * Checks the input without writing anything, so a caller can prepare the server first. Returns it with the time
     * zone filled in.
     *
     * @param  array{company: string, name: string, email: string, password: string, timezone?: ?string}  $input
     * @return array{company: string, name: string, email: string, password: string, timezone: string}
     *
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        if ($refusal = $this->refusal()) {
            throw ValidationException::withMessages(['company' => $refusal]);
        }

        $input['timezone'] = ($input['timezone'] ?? null) ?: 'UTC';
        Validator::make($input, [
            'company' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => array_values(array_filter($this->passwordRules(), fn ($rule) => $rule !== 'confirmed')),
            'timezone' => ['required', 'timezone:all'],
        ])->validate();

        return $input;
    }

    /** Why it cannot run, asked before any prompt: null while no company exists. */
    public function refusal(): ?string
    {
        return Tenant::query()->exists() ? 'A company already exists. Its Admin adds everyone else in Settings.' : null;
    }
}

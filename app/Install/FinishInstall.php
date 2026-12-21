<?php

namespace App\Install;

use App\Actions\CreateFirstCompany;
use App\Models\User;
use App\Vault\ServerVaultKey;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The installer's last step, the one class that finishes a browser install: it makes the company and its first
 * Admin through CreateFirstCompany, makes VAULT_KEY first when the server has none so the Vault is on from the start,
 * then seals. Sealing records the version, deletes the install token and clears the caches, so a cached route or
 * configuration cannot keep the installer open. Signing the Admin in is the caller's: it needs the request.
 *
 * It checks no permission: the install token gate is what lets anyone reach it, so every route to it sits behind
 * EnsureInstallUnlocked. CreateFirstCompany refuses once any company exists, so it can finish an install only once.
 */
class FinishInstall
{
    public function __construct(
        private readonly CreateFirstCompany $create,
        private readonly ServerVaultKey $vaultKey,
        private readonly RecordInstallState $state,
        private readonly CloseInstaller $close,
        private readonly ReleaseCheck $releaseCheck,
    ) {}

    /**
     * @param  array<string, mixed>  $input  company, name, email, password, password_confirmation, timezone and release_check
     *
     * @throws ValidationException When a field is missing or wrong, or a company already exists. Nothing is written.
     * @throws InstallStepFailed When VAULT_KEY cannot be written. Nothing else is written.
     */
    public function __invoke(array $input): User
    {
        $valid = $this->create->validate(array_map(fn (mixed $value) => is_scalar($value) ? (string) $value : null, [
            'company' => $input['company'] ?? null,
            'name' => $input['name'] ?? null,
            'email' => strtolower(trim((string) ($input['email'] ?? ''))),
            'password' => $input['password'] ?? null,
            'timezone' => $input['timezone'] ?? null,
        ]));
        Validator::make($input, ['password' => ['confirmed'], 'release_check' => ['nullable', 'boolean']], [
            'password.confirmed' => 'The two passwords do not match.',
            'release_check.boolean' => 'Choose whether to check for new releases.',
        ])->validate();

        if ($this->vaultKey->ensure() === ServerVaultKey::FAILED) {
            throw new InstallStepFailed('VAULT_KEY could not be saved to .env, so nothing was created. Let the web server write .env, then try again.');
        }

        $admin = ($this->create)($valid);
        $this->releaseCheck->choose((bool) ($input['release_check'] ?? false));

        $this->state->seal();
        ($this->close)();

        return $admin;
    }
}

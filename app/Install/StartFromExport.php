<?php

namespace App\Install;

use App\Actions\CreateFirstCompany;
use App\Imports\ImportCompany;
use App\Imports\ImportRefused;
use App\Imports\ImportReport;
use App\Vault\ServerVaultKey;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StartFromExport
{
    public function __construct(
        private readonly CreateFirstCompany $first,
        private readonly ServerVaultKey $vaultKey,
        private readonly ImportCompany $import,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException When a field is missing or wrong, or a company already exists. Nothing is written.
     * @throws InstallStepFailed When VAULT_KEY cannot be written. Nothing else is written.
     * @throws ImportRefused When the archive cannot be imported; nothing is left behind.
     */
    public function __invoke(string $archive, array $input): ImportReport
    {
        $valid = $this->first->validate(array_map(fn (mixed $value) => is_scalar($value) ? (string) $value : null, [
            'company' => $input['company'] ?? null,
            'name' => $input['name'] ?? null,
            'email' => strtolower(trim((string) ($input['email'] ?? ''))),
            'password' => $input['password'] ?? null,
            'timezone' => $input['timezone'] ?? null,
        ]));
        Validator::make($input, ['password' => ['confirmed']], ['password.confirmed' => 'The two passwords do not match.'])->validate();

        if ($this->vaultKey->ensure() === ServerVaultKey::FAILED) {
            throw new InstallStepFailed('VAULT_KEY could not be saved to .env, so nothing was imported. Let the web server write .env, then try again.');
        }

        return ($this->import)($archive, [
            'company' => $valid['company'],
            'subdomain' => Str::limit(Str::slug($valid['company']), 30, '') ?: 'company',
            'name' => $valid['name'],
            'email' => $valid['email'],
            'password' => $valid['password'],
            'timezone' => $valid['timezone'],
            'verified' => true,
        ]);
    }
}

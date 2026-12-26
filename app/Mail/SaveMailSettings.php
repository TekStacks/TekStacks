<?php

namespace App\Mail;

use App\Audit\Audit;
use App\Models\User;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Saves the install's Mail settings: the switch and the SMTP server, written to .env through MailEnvFile as `php
 * artisan mail:setup` writes them, then applied to the running app. When the mailer delivers through something other
 * than SMTP, such as ses, only the switch and the From address and name are written and the mailer stays. Needs
 * `settings.manage` and the section offered (MailSettingsVisibility), and is refused when the server's environment
 * sets mail or .env cannot be written, since writing it would change nothing. Audited without the password.
 */
final class SaveMailSettings
{
    public function __construct(private MailEnvFile $file) {}

    /**
     * @param  array<string, mixed>  $data  enabled, host, port, encryption, username, password (blank keeps the saved
     *                                      one, since the form never shows it back, unless username is blank),
     *                                      from_address and from_name (blank keeps the one set now); with mail off
     *                                      only the switch is written
     * @return list<string> the settings that changed
     */
    public function save(User $actor, array $data): array
    {
        Authorize::to($actor, 'settings.manage');
        if (! app(MailSettingsVisibility::class)->shown()) {
            throw new AuthorizationException('Mail is set up by TekStacks for every company.');
        }
        if ($this->file->setOnServer()) {
            throw new Conflict('Mail is set on the server. Change it there.');
        }

        $sending = fn () => (bool) ($data['enabled'] ?? false);
        $smtp = fn () => $sending() && MailSettings::otherMailer() === null;
        $valid = Validator::make($data, [
            'enabled' => ['required', 'boolean'],
            'host' => [Rule::requiredIf($smtp), 'nullable', 'string', 'max:255', 'not_regex:/\s/'],
            'port' => [Rule::requiredIf($smtp), 'nullable', 'integer', 'between:1,65535'],
            'encryption' => [Rule::requiredIf($smtp), 'nullable', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'username' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'from_address' => [Rule::requiredIf($sending), 'nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
        ], [
            'from_name.not_regex' => 'The From name cannot hold a line break or other control character.',
        ])->validate();

        $values = ['MAIL_ENABLED' => $valid['enabled'] ? 'true' : 'false'];
        if ($valid['enabled'] && MailSettings::otherMailer() !== null) {
            // The transport is not one set up here, so only the sender is written and the mailer stays.
            $values['MAIL_FROM_ADDRESS'] = trim((string) $valid['from_address']);
            if (filled($valid['from_name'] ?? null)) {
                $values['MAIL_FROM_NAME'] = trim($valid['from_name']);
            }
        } elseif ($valid['enabled']) {
            $values = MailEnvFile::smtp(
                (string) $valid['host'],
                (int) $valid['port'],
                (string) $valid['encryption'],
                $valid['username'] ?? null,
                $valid['password'] ?? null,
                (string) $valid['from_address'],
                $valid['from_name'] ?? null,
            );
            // A blank password keeps the saved one, unless there is no username to sign in with.
            if ($values['MAIL_PASSWORD'] === null && $values['MAIL_USERNAME'] !== null) {
                unset($values['MAIL_PASSWORD']);
            }
        }

        $changes = $this->changes($values);
        $this->file->write($values);
        MailEnvFile::apply($values);

        if ($changes['attributes'] !== []) {
            Audit::record('mail_settings', 'updated', null, $changes);
        }

        return array_keys($changes['attributes']);
    }

    /**
     * What the write changes, setting by setting as Settings names them, against the configuration running now. The
     * password is named, never logged.
     *
     * @param  array<string, string|null>  $values
     * @return array{attributes: array<string, mixed>, old: array<string, mixed>}
     */
    private function changes(array $values): array
    {
        $smtp = config('mail.mailers.smtp', []);
        $settings = [
            'enabled' => [MailSwitch::on(), $values['MAIL_ENABLED'] === 'true'],
        ];
        if (isset($values['MAIL_HOST'])) {
            $settings += [
                'host' => [$smtp['host'] ?? null, $values['MAIL_HOST']],
                'port' => [isset($smtp['port']) ? (int) $smtp['port'] : null, (int) $values['MAIL_PORT']],
                'encryption' => [
                    ['scheme' => $smtp['scheme'] ?? null, 'auto_tls' => ($smtp['auto_tls'] ?? null) === false ? false : null],
                    ['scheme' => $values['MAIL_SCHEME'], 'auto_tls' => ($values['MAIL_AUTO_TLS'] ?? null) === 'false' ? false : null],
                ],
                'username' => [$smtp['username'] ?? null, $values['MAIL_USERNAME']],
                'password' => [$smtp['password'] ?? null, array_key_exists('MAIL_PASSWORD', $values) ? $values['MAIL_PASSWORD'] : $smtp['password'] ?? null],
            ];
        }
        if (isset($values['MAIL_FROM_ADDRESS'])) {
            $settings += [
                'from_address' => [config('mail.from.address'), $values['MAIL_FROM_ADDRESS']],
                'from_name' => [config('mail.from.name'), $values['MAIL_FROM_NAME'] ?? config('mail.from.name')],
            ];
        }

        $changes = ['attributes' => [], 'old' => []];
        foreach ($settings as $key => [$was, $now]) {
            if ($was === $now) {
                continue;
            }
            $changes['attributes'][$key] = match ($key) {
                'password' => '(changed)',
                'encryption' => MailSettings::encryption($now),
                default => $now,
            };
            if ($key !== 'password') {
                $changes['old'][$key] = $key === 'encryption' ? MailSettings::encryption($was) : $was;
            }
        }

        return $changes;
    }
}

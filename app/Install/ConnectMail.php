<?php

namespace App\Install;

use App\Audit\Audit;
use App\Mail\MailEnvFile;
use App\Mail\MailSettings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The installer's mail step: writes the SMTP server to .env through MailEnvFile, as Settings, Mail does, and applies
 * it to this request so a test message goes through it. Skipping writes mail off. It checks no permission: the
 * install token gate is what lets anyone reach it, so every route to it sits behind EnsureInstallUnlocked.
 */
class ConnectMail
{
    public function __construct(private readonly MailEnvFile $file, private readonly MailSettings $mail) {}

    /**
     * @param  array<string, mixed>  $input  host, port, encryption, username, password, from_address, from_name (blank keeps the app name) and test_to, the address a test message goes to
     *
     * @throws ValidationException When a field is missing or malformed.
     * @throws InstallStepFailed When the settings cannot be saved. Nothing is written to .env.
     */
    public function __invoke(array $input): void
    {
        $valid = $this->validate($input);

        // The test message opens a connection to this host.
        if (ProbeHostGuard::refuses($valid['host'])) {
            throw new InstallStepFailed('TekStacks does not connect to link-local or cloud metadata addresses, such as 169.254.169.254. Enter your mail server\'s own address.');
        }

        $values = MailEnvFile::smtp(
            $valid['host'],
            (int) $valid['port'],
            $valid['encryption'],
            $valid['username'] ?? null,
            $valid['password'] ?? null,
            $valid['from_address'],
            $valid['from_name'] ?? null,
        );
        $this->write($values);

        Audit::record('install', 'mail_configured', null, [
            'host' => $values['MAIL_HOST'],
            'port' => (int) $values['MAIL_PORT'],
            'encryption' => $valid['encryption'],
            'from_address' => $values['MAIL_FROM_ADDRESS'],
            'from_name' => $values['MAIL_FROM_NAME'] ?? null,
        ]);
    }

    /**
     * Leaves mail off.
     *
     * @throws InstallStepFailed When .env cannot be written.
     */
    public function skip(): void
    {
        // MAIL_MAILER is written too: it is how the installer knows the step is done (InstallSteps).
        $this->write(['MAIL_ENABLED' => 'false', 'MAIL_MAILER' => 'log']);

        Audit::record('install', 'mail_skipped');
    }

    /**
     * Sends the test message through the mail server just saved.
     *
     * @throws InstallStepFailed When the server refuses it. The message never holds the password.
     */
    public function sendTest(string $to): void
    {
        try {
            $this->mail->sendTestTo($to);
        } catch (Throwable $e) {
            $password = (string) config('mail.mailers.smtp.password');
            $reason = $password === '' ? $e->getMessage() : str_replace($password, '(the password)', $e->getMessage());

            throw new InstallStepFailed('The mail settings are saved, but the test message failed: '.$reason);
        }
    }

    /**
     * @param  array<string, string|null>  $values
     *
     * @throws InstallStepFailed When the server's environment sets mail or the web server cannot write .env.
     */
    private function write(array $values): void
    {
        if ($this->file->setOnServer()) {
            throw new InstallStepFailed('The server\'s own environment sets mail, or the web server cannot write '.$this->file->path().'. Let it write that file and take the MAIL_ settings out of the server\'s environment, then try again.');
        }

        try {
            $this->file->write($values);
        } catch (RuntimeException $e) {
            throw new InstallStepFailed('The mail settings could not be saved: '.$e->getMessage().' Fix that, then try again.');
        }

        config(MailEnvFile::config($values));
        app('mail.manager')->forgetMailers();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{host: string, port: int|string, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}
     */
    private function validate(array $input): array
    {
        return Validator::make($input, [
            // A host name, an IPv4 or an IPv6 address: nothing that could add to the connection.
            'host' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._:\-]+\z/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'username' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'from_address' => ['required', 'email', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'from_name' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'test_to' => ['nullable', 'email', 'max:255'],
        ], [
            'host.regex' => 'Enter a host name or an IP address.',
            'username.not_regex' => 'The username cannot hold control characters.',
            'password.not_regex' => 'The password cannot hold control characters.',
            'from_name.not_regex' => 'The From name cannot hold a line break or other control character.',
        ])->validate();
    }
}

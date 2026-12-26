<?php

namespace App\Console\Commands;

use App\Mail\MailEnvFile;
use App\Mail\MailSettings;
use App\Mail\MailSwitch;
use App\Support\OutboundFailure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Asks whether this install sends mail and, if so, for the SMTP server, and writes the answers to .env through
 * MailEnvFile, the writer Settings, Mail uses too, then applies them to the running app as Settings, Mail does: a cached
 * configuration is cleared and queue workers restart. MAIL_ENABLED is always written as true or false. A mailer that
 * delivers through something other than SMTP, such as ses, is replaced only when the person says so; log and array,
 * which deliver nowhere, are replaced without asking. Rerun it to change the settings.
 */
class MailSetup extends Command
{
    protected $signature = 'mail:setup';

    protected $description = 'Turn mail on with an SMTP server, or off, in .env';

    public function handle(): int
    {
        if (! $this->confirm('Does this instance send mail?', MailSwitch::on())) {
            $this->save(['MAIL_ENABLED' => 'false']);
            $this->components->info('Mail is off. Every flow takes its no-mail way.');

            return self::SUCCESS;
        }

        $other = MailSettings::otherMailer();
        if ($other !== null && ! $this->confirm("This install sends mail through {$other}, set in .env. Replace it with an SMTP server?", false)) {
            $this->save(['MAIL_ENABLED' => 'true']);
            $this->components->info("Mail is on through {$other}.");

            return self::SUCCESS;
        }

        $smtp = config('mail.mailers.smtp');
        $answers = [
            'host' => (string) $this->ask('SMTP host', $smtp['host'] ?? null),
            'port' => (string) $this->ask('SMTP port', (string) ($smtp['port'] ?? 587)),
            'encryption' => $this->choice('Encryption', array_keys(MailSettings::ENCRYPTIONS), MailSettings::encryption($smtp)),
            'username' => (string) $this->ask('SMTP username (blank for none)', $smtp['username'] ?? null),
            'password' => (string) $this->secret('SMTP password (blank for none)'),
            'from' => (string) $this->ask('From address', config('mail.from.address')),
            'from_name' => (string) $this->ask('From name', config('mail.from.name')),
        ];

        $validator = Validator::make($answers, [
            'host' => ['required', 'string', 'not_regex:/\s/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'not_regex:/[\r\n]/'],
            'password' => ['nullable', 'string', 'not_regex:/[\r\n]/'],
            'from' => ['required', 'email'],
            'from_name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
        ], [
            'from_name.not_regex' => 'The From name cannot hold a line break or other control character.',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $this->save(MailEnvFile::smtp(
            $answers['host'],
            (int) $answers['port'],
            $answers['encryption'],
            $answers['username'],
            $answers['password'],
            $answers['from'],
            $answers['from_name'],
        ));
        $this->components->info('Mail is on through '.$answers['host'].'.');

        if (! $this->confirm('Send a test message?', true)) {
            return self::SUCCESS;
        }

        return $this->sendTest((string) $this->ask('Send it to', $answers['from']));
    }

    private function sendTest(string $to): int
    {
        app('mail.manager')->purge('smtp');

        try {
            Mail::mailer('smtp')->raw(
                'This is a test message from TekStacks. Mail is set up and working.',
                fn ($message) => $message->to($to)->subject('TekStacks test message'),
            );
        } catch (Throwable $e) {
            $smtp = (array) config('mail.mailers.smtp', []);
            OutboundFailure::log('Test mail failed', $e, ['host' => $smtp['host'] ?? null, 'port' => $smtp['port'] ?? null], [$smtp['password'] ?? null]);
            $this->components->error('The settings are saved, but the test message failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Test message sent to {$to}.");

        return self::SUCCESS;
    }

    /**
     * Writes the lines to .env and puts them into the running app, queue workers included.
     *
     * @param  array<string, string|null>  $values
     */
    private function save(array $values): void
    {
        app(MailEnvFile::class)->write($values);
        MailEnvFile::apply($values);
    }
}

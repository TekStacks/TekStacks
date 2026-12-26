<?php

namespace App\Mail;

use App\Models\User;
use App\Support\OutboundFailure;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The install's mail as it runs now, read from the configuration that .env or the server's environment sets, for
 * Settings to show, and Send test. Written by SaveMailSettings, through MailEnvFile.
 */
final class MailSettings
{
    /**
     * How the SMTP connection is secured: STARTTLS when the server offers it, TLS from the first byte, or none, which
     * sends in the clear even when the server offers STARTTLS.
     */
    public const ENCRYPTIONS = ['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => 'None'];

    /**
     * The mailers Settings and `mail:setup` set up: SMTP, and the ones an install starts with, which deliver nowhere.
     */
    public const SET_UP_HERE = ['smtp', 'log', 'array'];

    /**
     * The mailer the install sends through when it is one not set up here, such as ses; null for SMTP or an install
     * not set up yet.
     */
    public static function otherMailer(): ?string
    {
        $mailer = (string) config('mail.default');

        return in_array($mailer, self::SET_UP_HERE, true) ? null : $mailer;
    }

    /**
     * The switch and the SMTP server, never the password itself, only whether one is set.
     *
     * @return array{enabled: bool, host: ?string, port: ?int, encryption: string, username: ?string, password_set: bool, from_address: ?string, from_name: ?string}
     */
    public function current(): array
    {
        $smtp = config('mail.mailers.smtp', []);
        $port = (int) ($smtp['port'] ?? 0);

        return [
            'enabled' => MailSwitch::on(),
            'host' => $smtp['host'] ?? null,
            'port' => $port ?: null,
            'encryption' => self::encryption($smtp),
            'username' => $smtp['username'] ?? null,
            'password_set' => filled($smtp['password'] ?? null),
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
        ];
    }

    /**
     * The key of ENCRYPTIONS an SMTP mailer's configuration sets.
     *
     * @param  array<string, mixed>  $smtp
     */
    public static function encryption(array $smtp): string
    {
        return match (true) {
            ($smtp['scheme'] ?? null) === 'smtps' => 'ssl',
            ($smtp['auto_tls'] ?? null) === false => 'none',
            (int) ($smtp['port'] ?? 0) === 465 => 'ssl',
            default => 'tls',
        };
    }

    /** Sends a short message to the person through the install's mailer. Throws when the server refuses it. */
    public function sendTest(User $to): void
    {
        $this->sendTestTo($to->email, $to->name);
    }

    /** Sends the short message to an address. Throws when the server refuses it. */
    public function sendTestTo(string $address, ?string $name = null): void
    {
        try {
            Mail::raw('This is a test message from TekStacks. Mail from this install reaches you.', fn ($message) => $message
                ->to($address, $name)
                ->subject('TekStacks test message'));
        } catch (Throwable $e) {
            $mailer = (array) config('mail.mailers.'.config('mail.default'), []);
            OutboundFailure::log('Test mail failed', $e, ['host' => $mailer['host'] ?? null, 'port' => $mailer['port'] ?? null], [$mailer['password'] ?? null]);

            throw $e;
        }
    }
}

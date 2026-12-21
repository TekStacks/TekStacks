<?php

namespace App\Mail;

use App\Support\EnvFile;
use Dotenv\Repository\RepositoryInterface;
use Illuminate\Support\Facades\Artisan;

/**
 * The install's mail lines in .env: `php artisan mail:setup` and Settings, Mail both write here, so .env is the one
 * place mail is set. It only ever rewrites the MAIL_* keys below, replacing a line or adding one.
 */
class MailEnvFile extends EnvFile
{
    public const KEYS = ['MAIL_ENABLED', 'MAIL_MAILER', 'MAIL_SCHEME', 'MAIL_AUTO_TLS', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'];

    /** @param  RepositoryInterface|null  $env  the process environment as Laravel loaded it; Laravel's own by default */
    public function __construct(?RepositoryInterface $env = null)
    {
        parent::__construct(self::KEYS, $env);
    }

    /**
     * The lines that send mail through an SMTP server. A blank username or password is written as null; a blank From
     * name is left out, keeping the one set now.
     *
     * @param  string  $encryption  a key of MailSettings::ENCRYPTIONS
     * @return array<string, string|null>
     */
    public static function smtp(string $host, int $port, string $encryption, ?string $username, ?string $password, string $fromAddress, ?string $fromName = null): array
    {
        $lines = [
            'MAIL_ENABLED' => 'true',
            'MAIL_MAILER' => 'smtp',
            // tls lets the mailer upgrade with STARTTLS when the server offers it; ssl is TLS from the first byte;
            // none turns the upgrade off. MAIL_AUTO_TLS is written only for none.
            'MAIL_SCHEME' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            ...($encryption === 'none' ? ['MAIL_AUTO_TLS' => 'false'] : []),
            'MAIL_HOST' => trim($host),
            'MAIL_PORT' => (string) $port,
            'MAIL_USERNAME' => filled($username) ? trim($username) : null,
            'MAIL_PASSWORD' => filled($password) ? $password : null,
            'MAIL_FROM_ADDRESS' => trim($fromAddress),
        ];
        if (filled($fromName)) {
            $lines['MAIL_FROM_NAME'] = trim($fromName);
        }

        return $lines;
    }

    /**
     * Sets each key in .env as EnvFile does. An SMTP write without MAIL_AUTO_TLS takes its line out, so STARTTLS is
     * back on.
     *
     * @param  array<string, string|null>  $values
     * @param  list<string>  $forget
     */
    public function write(array $values, array $forget = []): void
    {
        if (array_key_exists('MAIL_SCHEME', $values) && ! array_key_exists('MAIL_AUTO_TLS', $values)) {
            $forget[] = 'MAIL_AUTO_TLS';
        }

        parent::write($values, $forget);
    }

    /**
     * The running configuration the lines set, so this request uses what was just written. A line left out leaves its
     * setting as it is.
     *
     * @param  array<string, string|null>  $values
     * @return array<string, mixed>
     */
    public static function config(array $values): array
    {
        $config = ['mail.enabled' => $values['MAIL_ENABLED'] === 'true'];
        if (! $config['mail.enabled']) {
            return $config;
        }

        $map = [
            'MAIL_MAILER' => 'mail.default',
            'MAIL_SCHEME' => 'mail.mailers.smtp.scheme',
            'MAIL_HOST' => 'mail.mailers.smtp.host',
            'MAIL_PORT' => 'mail.mailers.smtp.port',
            'MAIL_USERNAME' => 'mail.mailers.smtp.username',
            'MAIL_PASSWORD' => 'mail.mailers.smtp.password',
            'MAIL_FROM_ADDRESS' => 'mail.from.address',
            'MAIL_FROM_NAME' => 'mail.from.name',
        ];
        foreach ($map as $key => $setting) {
            if (array_key_exists($key, $values)) {
                $config[$setting] = $key === 'MAIL_PORT' ? (int) $values[$key] : $values[$key];
            }
        }
        if (array_key_exists('MAIL_SCHEME', $values)) {
            $config['mail.mailers.smtp.auto_tls'] = ($values['MAIL_AUTO_TLS'] ?? null) === 'false' ? false : null;
        }

        return $config;
    }

    /**
     * Puts the lines just written into the running app: its configuration, the mailers built from it, the cached
     * configuration when there is one (it would hide the new .env), and queue workers, which finish their job and
     * start again with what is saved.
     *
     * @param  array<string, string|null>  $values
     */
    public static function apply(array $values): void
    {
        config(self::config($values));
        app('mail.manager')->forgetMailers();

        if (app()->configurationIsCached()) {
            Artisan::call('config:clear');
        }
        Artisan::call('queue:restart');
    }

    /**
     * Whether writing the file would change nothing: a mail key comes from the server's own environment (docker compose
     * environment:, for one), which wins over .env, or the file cannot be written by the app.
     */
    public function setOnServer(): bool
    {
        return $this->fromServer() !== [] || ! $this->writable();
    }
}

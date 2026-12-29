<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;
use App\Services\Checks\CheckService;
use Fiber;

/**
 * Tests mail servers over SMTP: connects on port 25 to the address already checked, reads the banner, sends EHLO,
 * starts TLS when the server offers it, reads the certificate and sends QUIT. It never sends MAIL FROM, RCPT TO or DATA,
 * so no mail is sent. Several servers are tested side by side, each in a fiber, so the whole takes about as long as the
 * slowest, and each within its own time budget.
 */
class SmtpCheck
{
    /** Seconds one server's test may take, TLS handshake included. */
    public const BUDGET = 15.0;

    public function __construct(private readonly SmtpProbe $probe) {}

    /**
     * @param  array<int, array{host: string, address: string}>  $targets
     * @param  string  $domain  the domain being checked, for the log
     * @return array<int, list<array<string, mixed>>> the checks for each target, keyed as given
     */
    public function checkAll(array $targets, string $domain): array
    {
        [$fibers, $deadlines, $results] = [[], [], []];
        foreach ($targets as $index => $target) {
            $fibers[$index] = new Fiber(fn () => $this->checks($target['host'], $target['address'], $domain));
            $deadlines[$index] = microtime(true) + self::BUDGET;
            $fibers[$index]->start();
        }

        while ($fibers !== []) {
            foreach ($fibers as $index => $fiber) {
                if ($fiber->isTerminated()) {
                    $results[$index] = $fiber->getReturn();
                    unset($fibers[$index]);

                    continue;
                }
                $fiber->resume(microtime(true) >= $deadlines[$index] ? SmtpWait::TIMED_OUT : null);
            }
            if ($fibers !== []) {
                usleep(5000);
            }
        }

        return $results;
    }

    /** @return list<array<string, mixed>> the checks for mail server $host, tested at its checked address $address */
    private function checks(string $host, string $address, string $domain): array
    {
        $started = hrtime(true);
        try {
            $session = $this->probe->connect($address);
        } catch (CheckFailed $e) {
            $cause = is_string($e->cause) ? $e->cause : $e->getMessage();
            $seen = "{$host} ({$address}) on port 25 from TekStacks";
            $words = match (true) {
                stripos($cause, 'timed out') !== false || str_contains($cause, '(110)') => "Could not reach {$seen}: no answer in time. If every server fails this way, the network TekStacks runs on may block outbound port 25.",
                stripos($cause, 'refused') !== false || str_contains($cause, '(111)') => "{$host} ({$address}) refused the connection on port 25 from TekStacks.",
                default => "Could not connect to {$seen}.",
            };
            CheckService::log('Mail check failed', $e, ['asked' => $domain, 'check' => "SMTP on {$host}", 'address' => $address]);
            // A refusal is the server's answer; anything else means it was not reached.
            $refused = stripos($cause, 'refused') !== false || str_contains($cause, '(111)');

            return [MailReport::check('fail', "SMTP on {$host}", $words) + ($refused ? [] : ['unanswered' => true])];
        }

        try {
            return $this->converse($session, $host, $address, $started);
        } finally {
            $session->close();
        }
    }

    /** @return list<array<string, mixed>> what a connected server said, from its banner to QUIT */
    private function converse(SmtpSession $session, string $host, string $address, int|float $started): array
    {
        $title = "SMTP on {$host}";
        $banner = $session->read();
        $ms = (int) round((hrtime(true) - $started) / 1e6);

        if ($banner === null) {
            return [MailReport::check('fail', $title, "{$address} accepted the connection on port 25 but sent no greeting in time.") + ['unanswered' => true]];
        }
        if ($banner->code !== 220) {
            return [MailReport::check('fail', $title, "{$address} answered on port 25 with {$banner->code} instead of a 220 greeting, so it is not accepting mail.", $banner->raw())];
        }

        $session->send('EHLO '.self::heloName());
        $ehlo = $session->read();
        if ($ehlo === null || $ehlo->code !== 250) {
            $this->quit($session);

            return [MailReport::check('fail', $title, "{$address} greeted but did not accept EHLO.", array_merge($banner->raw(), $ehlo?->raw() ?? []))
                + ($ehlo === null ? ['unanswered' => true] : [])];
        }

        $checks = [MailReport::check('pass', $title, "{$address} answered on port 25 in {$ms} ms.", $banner->raw())];
        $tls = "STARTTLS on {$host}";
        if (! $ehlo->offers('STARTTLS')) {
            $this->quit($session);
            $checks[] = MailReport::check('fail', $tls, "{$host} does not offer STARTTLS, so mail to it travels unencrypted.");

            return $checks;
        }

        $session->send('STARTTLS');
        $ready = $session->read();
        if ($ready === null || $ready->code !== 220) {
            $this->quit($session);
            $checks[] = MailReport::check('fail', $tls, "{$host} offers STARTTLS but refused to start it.", $ready?->raw() ?? [])
                + ($ready === null ? ['unanswered' => true] : []);

            return $checks;
        }

        $certificate = $session->startTls($host);
        if ($certificate === null) {
            $checks[] = MailReport::check('fail', $tls, "{$host} offers STARTTLS but the TLS handshake failed, so senders fall back to unencrypted mail or give up.");

            return $checks;
        }

        $this->quit($session);
        $checks[] = MailReport::check('pass', $tls, "{$host} offers STARTTLS and the TLS handshake succeeded.");
        $checks[] = self::certificateCheck($host, $certificate);

        return $checks;
    }

    /** @return array<string, mixed> */
    private static function certificateCheck(string $host, SmtpCertificate $certificate): array
    {
        $title = "Certificate for {$host}";
        $days = (int) now()->startOfDay()->diffInDays($certificate->expires->startOfDay(), false);
        $values = [
            "Issuer: {$certificate->issuer}",
            'Expires: '.$certificate->expires->format('Y-m-d').' ('.match (true) {
                $days === 0 => 'today',
                $days > 0 => 'in '.$days.' '.($days === 1 ? 'day' : 'days'),
                default => -$days.' '.($days === -1 ? 'day' : 'days').' ago',
            }.')',
            'Names: '.implode(', ', $certificate->names),
        ];

        $problems = [];
        if ($certificate->expires->isPast()) {
            $problems[] = 'The certificate expired on '.$certificate->expires->format('Y-m-d').'.';
        }
        if (! $certificate->matches($host)) {
            $problems[] = "The certificate does not cover {$host}.";
        }
        if ($certificate->trusted === false && ! $certificate->expires->isPast()) {
            $problems[] = 'The certificate is not publicly trusted: it is self signed or from an authority senders do not know.';
        }
        if ($problems === [] && $certificate->trusted === null) {
            return MailReport::check('info', $title, "The certificate covers {$host} and has not expired. Whether it is publicly trusted is unknown: the server running TekStacks has no list of trusted authorities.", $values);
        }
        if ($problems === []) {
            return MailReport::check('pass', $title, "The certificate covers {$host}, is publicly trusted and has not expired.", $values);
        }
        $problems[] = 'Senders that verify it will not deliver.';

        return MailReport::check($certificate->expires->isPast() ? 'fail' : 'warn', $title, implode(' ', $problems), $values);
    }

    private function quit(SmtpSession $session): void
    {
        $session->send('QUIT');
        $session->read();
    }

    /** The name given in EHLO: the app's own host name. */
    private static function heloName(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : 'localhost';
    }
}

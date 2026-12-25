<?php

namespace App\Services\Checks\Mail;

/** One SMTP reply: its three digit code and the text of each of its lines, cleaned to valid UTF-8. */
final class SmtpReply
{
    /** @var list<string> */
    public readonly array $lines;

    /** @param  list<string>  $lines */
    public function __construct(public readonly int $code, array $lines)
    {
        $this->lines = array_map(fn (string $line) => mb_scrub($line, 'UTF-8'), array_values($lines));
    }

    /**
     * Reads a reply from its raw lines, such as "250-mx1.example.com" and "250 STARTTLS".
     *
     * @param  list<string>  $raw
     */
    public static function parse(array $raw): self
    {
        return new self((int) substr($raw[0] ?? '', 0, 3), array_map(fn (string $line) => rtrim(substr($line, 4)), array_values($raw)));
    }

    /** Whether an EHLO reply lists $keyword among the server's extensions. */
    public function offers(string $keyword): bool
    {
        foreach (array_slice($this->lines, 1) as $line) {
            if (strcasecmp((string) strtok($line.' ', ' '), $keyword) === 0) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the reply as the server sent it, one line per entry */
    public function raw(): array
    {
        return array_map(fn (string $line) => trim("{$this->code} {$line}"), $this->lines);
    }
}

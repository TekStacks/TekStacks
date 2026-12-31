<?php

namespace App\Renewals;

use App\Auth\Actor;
use App\Models\User;
use App\Support\RecordLink;
use App\Tenancy\Tenancy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A user's private iCalendar feed of renewals. The link carries one random token and nothing else; only its hash is
 * stored, so the link is shown once and a reset stops the old one.
 */
final class CalendarFeed
{
    public const PAST_DAYS = 30;

    public const FUTURE_DAYS = 400;

    /**
     * A new link for $user's feed, stopping the old one. Only the person whose feed it is resets it; null is the
     * system.
     */
    public function reset(?Actor $actor, User $user): string
    {
        if ($actor !== null && ! ($actor instanceof User && $actor->is($user))) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
        $token = Str::random(48);
        $user->forceFill(['calendar_token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public function urlFor(User $user, string $token): string
    {
        return $user->tenant->url('/calendar/'.$token.'.ics');
    }

    public function userFor(string $token): ?User
    {
        return strlen($token) === 48 ? User::where('calendar_token_hash', hash('sha256', $token))->whereNull('deactivated_at')->first() : null;
    }

    public function render(User $user, Renewals $renewals): string
    {
        $tenant = app(Tenancy::class)->tenant();
        // Vault entries never leave TekStacks, not even their labels.
        $entries = $renewals->between(today()->subDays(self::PAST_DAYS), today()->addDays(self::FUTURE_DAYS), $user, array_values(array_diff(array_keys(Renewals::KINDS), ['secret'])));
        $stamp = now()->utc()->format('Ymd\THis\Z');

        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//TekStacks//Renewals//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($tenant->name.' renewals'), 'REFRESH-INTERVAL;VALUE=DURATION:PT6H'];
        foreach ($entries as $entry) {
            /** @var Carbon $date */
            $date = $entry['date'];
            $lines = [...$lines,
                'BEGIN:VEVENT',
                'UID:'.hash('sha256', $entry['kind'].$entry['url'].$entry['title']).'@tekstacks',
                'DTSTAMP:'.$stamp,
                'DTSTART;VALUE=DATE:'.$date->format('Ymd'),
                'DTEND;VALUE=DATE:'.$date->copy()->addDay()->format('Ymd'),
                'SUMMARY:'.self::escape($entry['title']),
                ...($entry['detail'] ? ['DESCRIPTION:'.self::escape($entry['detail'])] : []),
                'URL:'.RecordLink::for($tenant, $entry['record']),
                'TRANSP:TRANSPARENT',
                'END:VEVENT',
            ];
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function escape(string $text): string
    {
        // A lone carriage return would end the line early in some calendar apps, so it becomes a line break too.
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\\,', '\\n', '\\n', '\\n'], $text);
    }

    /** Lines longer than 75 octets continue on the next, as RFC 5545 asks. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
        }

        return $out.$line;
    }
}

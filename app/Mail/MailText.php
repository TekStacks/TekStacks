<?php

namespace App\Mail;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Mail lines are text, not Markdown. Names a customer typed (a company, a person, a device) reach mail sent to other
 * people, so a "[link](url)" in one must not become a live link in a TekStacks message. The notification template runs
 * every line, greeting and salutation through plain(); a line that means its Markdown is passed as an HtmlString.
 */
final class MailText
{
    /** Markdown's punctuation escaped and line breaks flattened; HTML is escaped by Blade afterward. */
    public static function plain(string|Htmlable|null $text): string|Htmlable
    {
        if ($text instanceof Htmlable) {
            return $text;
        }

        return (string) preg_replace('/([\\\\`*_{}\[\]()#+!|~-])/', '\\\\$1', str_replace(["\r\n", "\r", "\n"], ' ', (string) $text));
    }
}

<?php

namespace App\Support;

use Aws\Exception\AwsException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes a failed call to another server to the app's log, with the cause and never a credential: query strings and
 * user info are stripped from every address in the text, and a reply is cut short.
 */
final class OutboundFailure
{
    private const REPLY_LENGTH = 500;

    /**
     * Logs a warning naming what failed and why.
     *
     * @param  array<string, mixed>  $context  what was asked, such as a host or a record's public id
     * @param  list<string|null>  $secrets  keys or passwords the request carried, removed from the cause
     */
    public static function log(string $what, Throwable|Response $cause, array $context = [], array $secrets = []): void
    {
        Log::warning($what, $context + self::cause($cause, $secrets));
    }

    /**
     * The cause, as log context: the exception's class and message with those it wraps, or the reply's status and the
     * start of its body. Secrets are removed before the text is cut, so none is left in part.
     *
     * @param  list<string|null>  $secrets  keys or passwords to remove
     * @return array<string, int|string>
     */
    public static function cause(Throwable|Response $cause, array $secrets = []): array
    {
        if ($cause instanceof Response) {
            return ['status' => $cause->status(), 'reply' => self::clean($cause->body(), $secrets, self::REPLY_LENGTH)];
        }

        $chain = [];
        for ($e = $cause; $e !== null && count($chain) < 3; $e = $e->getPrevious()) {
            $chain[] = class_basename($e).': '.$e->getMessage()
                .($e instanceof AwsException && $e->getAwsErrorCode() ? " ({$e->getAwsErrorCode()}: {$e->getAwsErrorMessage()})" : '');
        }

        return ['error' => self::clean(implode(' Caused by ', $chain), $secrets, self::REPLY_LENGTH * 2)];
    }

    /**
     * The text without addresses' credentials or the secrets, then cut to the limit.
     *
     * @param  list<string|null>  $secrets
     */
    private static function clean(string $text, array $secrets, int $limit): string
    {
        $secrets = array_values(array_filter($secrets, fn (?string $secret) => $secret !== null && $secret !== ''));
        $text = self::redact($text);

        return Str::limit($secrets === [] ? $text : str_replace($secrets, '(secret)', $text), $limit);
    }

    /** The text with every web address's user info and query string removed. */
    public static function redact(string $text): string
    {
        return (string) preg_replace(['#(https?://)[^/\s@"\'<>]+@#i', '#(https?://[^\s?"\'<>]*)\?[^\s"\'<>]*#i'], ['$1', '$1'], $text);
    }
}

<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A form posted after its page expired goes back to that page with a sentence saying what happened,
 * not to a bare 419. Only for a stale CSRF token on a plain form
 * post; JSON and Livewire requests keep the 419, which the page handles itself.
 */
final class PageExpiredResponse
{
    public const MESSAGE = 'This page expired while it was open. Please try again.';

    private const SENSITIVE = ['_token', 'token', '*_token', 'code', 'recovery_code', '*password*', '*secret*', 'card*', '*_card*', 'cc_*', 'cvc', 'cvv', 'cvv2', 'credential'];

    public static function for(HttpException $e, Request $request): ?RedirectResponse
    {
        if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException
            || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return null;
        }

        $referer = (string) $request->headers->get('referer');
        $back = $referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost() ? $referer : $request->getSchemeAndHttpHost().'/';

        return redirect()->to($back)->withInput(self::safeInput($request->all()))->with('page_expired', self::MESSAGE);
    }

    /** Input without tokens, codes, passwords, secrets or card details, at any depth. */
    public static function safeInput(array $input): array
    {
        $kept = [];
        foreach ($input as $key => $value) {
            if (Str::is(self::SENSITIVE, Str::lower((string) $key))) {
                continue;
            }
            $kept[$key] = is_array($value) ? self::safeInput($value) : $value;
        }

        return Arr::where($kept, fn ($v) => ! is_object($v));
    }
}

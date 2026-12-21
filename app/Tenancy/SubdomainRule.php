<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Uniqueness is the caller's: it differs between sign up and a rename. A blocked word gets the same answer as a
 * reserved name, so the message never repeats it back.
 */
class SubdomainRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($message = self::problem(is_string($value) ? $value : '')) {
            $fail($message);
        }
    }

    public static function problem(string $slug): ?string
    {
        $min = (int) config('subdomains.min');
        $max = (int) config('subdomains.max');

        return match (true) {
            strlen($slug) < $min || strlen($slug) > $max => "Use {$min} to {$max} characters.",
            ! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slug) => 'Use lowercase letters, numbers and hyphens, not starting or ending with a hyphen.',
            str_contains($slug, '--') => 'Use one hyphen at a time.',
            ctype_digit($slug) => 'Include at least one letter.',
            self::isBlocked($slug) => 'That subdomain is not available. Try another.',
            default => null,
        };
    }

    private static function isBlocked(string $slug): bool
    {
        return in_array($slug, (array) config('subdomains.platform'), true) || app(BannedNameCheck::class)->blocksSubdomain($slug);
    }
}

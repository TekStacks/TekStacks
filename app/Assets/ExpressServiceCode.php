<?php

namespace App\Assets;

/**
 * Dell's express service code is the service tag read as a base 36 number
 * and written in base 10: tag 1234567 is 2302946863. Worked out, never typed.
 */
final class ExpressServiceCode
{
    public static function fromServiceTag(?string $serviceTag): ?string
    {
        $tag = strtoupper(trim((string) $serviceTag));

        if (! preg_match('/^[0-9A-Z]{5,7}$/', $tag)) {
            return null;
        }

        $value = 0;

        foreach (str_split($tag) as $character) {
            $value = $value * 36 + (int) base_convert($character, 36, 10);
        }

        return (string) $value;
    }

    /** The service tag an express service code stands for, if it is one. */
    public static function toServiceTag(string $code): ?string
    {
        $digits = str_replace(['-', ' '], '', trim($code));

        if (! ctype_digit($digits) || strlen($digits) < 6 || strlen($digits) > 11) {
            return null;
        }

        $tag = strtoupper(base_convert(ltrim($digits, '0') ?: '0', 10, 36));

        return strlen($tag) >= 5 && strlen($tag) <= 7 ? $tag : null;
    }

    /** The code in groups of three for reading aloud: 230-294-686-3. */
    public static function formatted(?string $serviceTag): ?string
    {
        $code = self::fromServiceTag($serviceTag);

        return $code === null ? null : implode('-', str_split($code, 3));
    }
}

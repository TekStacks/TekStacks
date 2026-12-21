<?php

namespace App\Files;

/**
 * A file name safe to store and to send back in a download header: no folders and no control characters. A name with a
 * slash makes every download of the file fail.
 */
final class FileName
{
    public static function clean(?string $name, string $fallback = 'file'): string
    {
        $name = trim(str_replace(['/', '\\'], '-', (string) preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $name)));

        return mb_substr($name !== '' ? $name : $fallback, 0, 255);
    }
}

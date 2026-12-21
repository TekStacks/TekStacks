<?php

namespace App\Imports;

use ZipArchive;

final class ArchiveMember
{
    /**
     * Streams a member to $chunk. The listing's size is what the caps were checked against, and a stream reads past it
     * when the listing lies, so reading stops there.
     *
     * @param  array{index: int, size: int}  $member
     * @param  callable(string): mixed  $chunk
     */
    public static function read(ZipArchive $zip, string $name, array $member, callable $chunk): void
    {
        $stream = $zip->getStreamIndex($member['index'], ZipArchive::FL_UNCHANGED);
        if (! is_resource($stream)) {
            throw new ImportRefused("This archive's {$name} cannot be read. Export it again.");
        }

        try {
            $read = 0;
            while (! feof($stream)) {
                $data = fread($stream, 65536);
                if ($data === false) {
                    throw new ImportRefused("This archive's {$name} cannot be read. Export it again.");
                }
                $read += strlen($data);
                if ($read > $member['size']) {
                    throw new ImportRefused("This archive's {$name} holds more than its listing says. Export it again.");
                }
                $chunk($data);
            }
        } finally {
            fclose($stream);
        }
    }
}

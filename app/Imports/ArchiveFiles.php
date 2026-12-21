<?php

namespace App\Imports;

use Illuminate\Http\UploadedFile;
use ZipArchive;

final class ArchiveFiles
{
    /** @var list<string> */
    private array $copies = [];

    public function __construct(private readonly ZipArchive $zip, private readonly ArchiveReport $archive) {}

    /**
     * The member for $publicId as an upload named $name, or null when the archive has no content for it. The member's
     * name is only looked up, never written: its bytes go to a temporary file TekStacks names.
     *
     * @throws ImportRefused when the member no longer matches the manifest
     */
    public function upload(string $publicId, string $name): ?UploadedFile
    {
        $member = 'files/'.$publicId;
        if (! in_array($member, $this->archive->uploads, true)) {
            return null;
        }
        $stat = $this->zip->statName($member, ZipArchive::FL_UNCHANGED);
        if ($stat === false) {
            throw new ImportRefused("This archive's {$member} cannot be read. Export it again.");
        }
        $this->copies[] = $copy = tempnam(sys_get_temp_dir(), 'import-file');
        $out = fopen($copy, 'w');
        $hash = hash_init('sha256');

        try {
            ArchiveMember::read($this->zip, $member, ['index' => $stat['index'], 'size' => $stat['size']], function (string $chunk) use ($out, $hash) {
                hash_update($hash, $chunk);
                fwrite($out, $chunk);
            });
        } finally {
            fclose($out);
        }
        if (! hash_equals($this->archive->hashes[$member] ?? '', hash_final($hash))) {
            throw new ImportRefused('This archive was changed after it was exported. Export it again.');
        }

        return new UploadedFile($copy, $name, null, null, true);
    }

    public function cleanUp(): void
    {
        array_map(fn (string $copy) => @unlink($copy), $this->copies);
        $this->copies = [];
    }
}

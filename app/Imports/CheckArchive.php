<?php

namespace App\Imports;

use App\Exports\CompanyExport;
use App\Exports\ExportSchema;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * The archive is untrusted whichever edition wrote it: nothing is extracted, and no member is read before every name
 * in the zip's listing has been checked.
 */
final class CheckArchive
{
    private const CHANGED = 'This archive was changed after it was exported. Export it again.';

    /** Every name an export writes: the manifest, the README, one CSV per table and the uploaded files. */
    private const MEMBER = '#^(manifest\.json|README\.txt|[a-z0-9_]+\.csv|files/[A-Za-z0-9_]+)$#D';

    private const UNIX_TYPE = 0170000;

    private const UNIX_FILE = 0100000;

    private const UNIX_LINK = 0120000;

    /** Longest header line read; a real one is a few hundred bytes. */
    private const HEADER_BYTES = 65536;

    public function __construct(private readonly ExportSchema $schema) {}

    /** @throws ImportRefused When the archive cannot be imported. Nothing was written. */
    public function __invoke(string $path): ArchiveReport
    {
        $zip = new ZipArchive;
        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportRefused('This file is not a TekStacks export zip.');
        }
        if (filesize($path) > config('import.archive_bytes')) {
            $zip->close();

            throw new ImportRefused('This archive is larger than the '.self::size(config('import.archive_bytes')).' an import accepts.');
        }

        try {
            $members = $this->members($zip);
            $manifest = $this->manifest($zip, $members);
            $this->checkListing($members, $manifest['files']);
            $this->checkRows($manifest['files']);
            $this->checkHashes($zip, $members, $manifest['files']);

            return $this->report($zip, $members, $manifest);
        } finally {
            $zip->close();
        }
    }

    /** @return array<string, array{index: int, size: int, comp_size: int}> by name */
    private function members(ZipArchive $zip): array
    {
        if ($zip->numFiles > config('import.files')) {
            throw new ImportRefused('This archive holds more than the '.Number::format(config('import.files')).' files an import accepts.');
        }
        $members = [];
        $expanded = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i, ZipArchive::FL_UNCHANGED | ZipArchive::FL_ENC_RAW);
            if ($stat === false) {
                throw new ImportRefused('This file is not a TekStacks export zip.');
            }
            $name = $stat['name'];
            $this->checkName($zip, $i, $name);
            if (isset($members[$name])) {
                throw new ImportRefused("This archive holds {$name} more than once.");
            }
            if ($stat['size'] > config('import.file_bytes')) {
                throw new ImportRefused("This archive's {$name} is larger than the ".self::size(config('import.file_bytes')).' an import accepts for one file.');
            }
            if ($stat['size'] > config('import.ratio') * max($stat['comp_size'], 1)) {
                throw new ImportRefused("This archive's {$name} unpacks to more than ".config('import.ratio').' times its packed size, which an import refuses.');
            }
            $expanded += $stat['size'];
            if ($expanded > config('import.expanded_bytes')) {
                throw new ImportRefused('This archive unpacks to more than the '.self::size(config('import.expanded_bytes')).' an import accepts.');
            }
            $members[$name] = ['index' => $i, 'size' => $stat['size'], 'comp_size' => $stat['comp_size']];
        }

        return $members;
    }

    /**
     * Checked on the raw bytes of the name in the zip's listing, before any of the member is read. The name is shown
     * without control or formatting characters, which could hide part of it.
     */
    private function checkName(ZipArchive $zip, int $index, string $name): void
    {
        $shown = Str::limit(preg_replace('/\p{C}/u', '', mb_scrub($name, 'UTF-8')), 100);
        if (preg_match('#^([/\\\\]|[A-Za-z]:)#', $name)) {
            throw new ImportRefused("This archive holds {$shown}, a path that starts at the root of a disk. An export never does.");
        }
        if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $name)) {
            throw new ImportRefused("This archive holds {$shown}, a path that climbs out of the archive. An export never does.");
        }
        $zip->getExternalAttributesIndex($index, $system, $attributes, ZipArchive::FL_UNCHANGED);
        $type = $system === ZipArchive::OPSYS_UNIX ? ($attributes >> 16) & self::UNIX_TYPE : 0;
        if ($type === self::UNIX_LINK) {
            throw new ImportRefused("This archive holds {$shown}, a link. An export never holds links.");
        }
        if (! preg_match(self::MEMBER, $name) || ! in_array($type, [0, self::UNIX_FILE], true)) {
            throw new ImportRefused("This archive holds {$shown}, which a TekStacks export never holds.");
        }
    }

    /**
     * @param  array<string, array{index: int, size: int, comp_size: int}>  $members
     * @return array{files: list<array{name: string, sha256: string, rows: ?int}>, former_left_out?: bool, links_emptied?: array<string, array<string, int>>}
     */
    private function manifest(ZipArchive $zip, array $members): array
    {
        if (! isset($members['manifest.json'])) {
            throw new ImportRefused('This archive has no manifest.json, so it is not a TekStacks export.');
        }
        if ($members['manifest.json']['size'] > config('import.manifest_bytes')) {
            throw new ImportRefused("This archive's manifest.json is larger than the ".self::size(config('import.manifest_bytes')).' an import accepts.');
        }
        $json = '';
        ArchiveMember::read($zip, 'manifest.json', $members['manifest.json'], function (string $chunk) use (&$json) {
            $json .= $chunk;
        });

        $unreadable = new ImportRefused("This archive's manifest.json cannot be read. Export it again.");
        $manifest = json_decode($json, true, 4);
        if (! is_array($manifest) || ! is_int($manifest['format_version'] ?? null)) {
            throw $unreadable;
        }
        if ($manifest['format_version'] < 1 || $manifest['format_version'] > CompanyExport::FORMAT_VERSION) {
            throw new ImportRefused("This archive is in export format {$manifest['format_version']}, which this TekStacks cannot read. Update TekStacks, then import again.");
        }
        $entry = fn ($file) => is_array($file) && is_string($file['name'] ?? null)
            && is_string($file['sha256'] ?? null) && preg_match('/^[0-9a-f]{64}$/D', $file['sha256'])
            && array_key_exists('rows', $file) && ($file['rows'] === null || (is_int($file['rows']) && $file['rows'] >= 0));
        if (! is_string($manifest['sha256'] ?? null) || ! is_array($manifest['files'] ?? null) || ! array_is_list($manifest['files'])
            || ! collect($manifest['files'])->every($entry)) {
            throw $unreadable;
        }
        $counts = fn ($columns) => is_array($columns) && collect($columns)->every(fn ($count, $column) => is_string($column) && is_int($count) && $count > 0);
        if (! is_bool($manifest['former_left_out'] ?? false) || ! is_array($manifest['links_emptied'] ?? [])
            || ! collect($manifest['links_emptied'] ?? [])->every(fn ($columns, $table) => is_string($table) && $counts($columns))) {
            throw $unreadable;
        }

        $hash = $manifest['sha256'];
        unset($manifest['sha256']);
        if (! hash_equals(hash('sha256', json_encode($manifest, JSON_UNESCAPED_SLASHES)), $hash)) {
            throw new ImportRefused(self::CHANGED);
        }

        return $manifest;
    }

    /**
     * Every name the manifest lists is then a member that passed checkName, so it is safe to show in a message.
     *
     * @param  array<string, array{index: int, size: int, comp_size: int}>  $members
     * @param  list<array{name: string, sha256: string, rows: ?int}>  $files
     */
    private function checkListing(array $members, array $files): void
    {
        $listed = array_column($files, 'name');
        $present = array_diff(array_keys($members), ['manifest.json']);
        if (count(array_unique($listed)) !== count($listed) || array_diff($present, $listed) || array_diff($listed, $present)) {
            throw new ImportRefused(self::CHANGED);
        }
    }

    /** @param  list<array{name: string, sha256: string, rows: ?int}>  $files */
    private function checkRows(array $files): void
    {
        foreach ($files as $file) {
            if (! str_ends_with($file['name'], '.csv')) {
                continue;
            }
            $cap = config('import.rows.tables.'.substr($file['name'], 0, -4)) ?? config('import.rows.default');
            if (($file['rows'] ?? 0) > $cap) {
                throw new ImportRefused("This archive's {$file['name']} lists ".Number::format($file['rows']).' rows, more than the '.Number::format($cap).' an import accepts for that table.');
            }
        }
    }

    /**
     * @param  array<string, array{index: int, size: int, comp_size: int}>  $members
     * @param  list<array{name: string, sha256: string, rows: ?int}>  $files
     */
    private function checkHashes(ZipArchive $zip, array $members, array $files): void
    {
        foreach (array_column($files, 'sha256', 'name') as $name => $sha256) {
            $hash = hash_init('sha256');
            ArchiveMember::read($zip, $name, $members[$name], fn (string $chunk) => hash_update($hash, $chunk));
            if (! hash_equals(hash_final($hash), $sha256)) {
                throw new ImportRefused(self::CHANGED);
            }
        }
    }

    private static function size(int $bytes): string
    {
        return Number::fileSize($bytes, maxPrecision: 1);
    }

    /**
     * @param  array<string, array{index: int, size: int, comp_size: int}>  $members
     * @param  array{files: list<array{name: string, sha256: string, rows: ?int}>, former_left_out?: bool, links_emptied?: array<string, array<string, int>>}  $manifest
     */
    private function report(ZipArchive $zip, array $members, array $manifest): ArchiveReport
    {
        $files = $manifest['files'];
        $known = $this->schema->importTables();
        $tables = $uploads = $ignoredTables = $ignoredColumns = [];
        foreach (array_column($files, 'name') as $name) {
            if (str_starts_with($name, 'files/')) {
                $uploads[] = $name;
            }
            if (! str_ends_with($name, '.csv')) {
                continue;
            }
            $table = substr($name, 0, -4);
            if (! in_array($table, $known, true)) {
                $ignoredTables[] = $table;

                continue;
            }
            $tables[] = $table;
            $unknown = array_values(array_diff($this->header($zip, $name, $members[$name]), $this->schema->columns($table)));
            if ($unknown) {
                $ignoredColumns[$table] = $unknown;
            }
        }

        // Only the links of tables in the archive, by columns this TekStacks has, so every name is safe to show.
        $emptied = [];
        foreach ($manifest['links_emptied'] ?? [] as $table => $columns) {
            if (in_array($table, $tables, true)) {
                $emptied[$table] = array_intersect_key($columns, array_flip($this->schema->columns($table)));
            }
        }

        return new ArchiveReport($tables, $uploads, $ignoredTables, $ignoredColumns, array_column($files, 'sha256', 'name'),
            $manifest['former_left_out'] ?? false, array_filter($emptied));
    }

    /**
     * @param  array{index: int, size: int, comp_size: int}  $member
     * @return list<string>
     */
    private function header(ZipArchive $zip, string $name, array $member): array
    {
        $stream = $zip->getStreamIndex($member['index'], ZipArchive::FL_UNCHANGED);
        if (! is_resource($stream)) {
            throw new ImportRefused("This archive's {$name} cannot be read. Export it again.");
        }
        $line = fgets($stream, self::HEADER_BYTES);
        fclose($stream);

        return array_values(array_filter(str_getcsv(rtrim((string) $line, "\r\n"), escape: ''), 'is_string'));
    }
}

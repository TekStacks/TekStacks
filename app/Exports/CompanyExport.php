<?php

namespace App\Exports;

use App\Files\FileStorage;
use App\Models\DataExport;
use App\Models\Tenant;
use App\Modules\CoreVersion;
use App\Support\CsvCell;
use App\Support\DatabaseSchema;
use App\Tenancy\TenantScope;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use ZipArchive;

/**
 * A company's records as a zip of CSV files, one per table: every table with its tenant_id, and the rows that
 * belong to those rows (ports, seats, checklist steps).
 * Secrets never leave: passwords, tokens, recovery codes and hashes are left out, and so are tables that hold
 * nothing but sign in machinery or billing. License keys are written decrypted, for an import to encrypt again.
 * Integer keys are never written: a record is named by its public id, and a column pointing at another record keeps
 * its name and carries that record's public id.
 */
final class CompanyExport
{
    /** Tables whose built in rows every install has under ids of its own; the export carries them so an import can match them by key. */
    private const SHARED = ['asset_types', 'manufacturers'];

    /** Encrypted columns written as their plain text. */
    private const DECRYPTED = ['licenses.license_key'];

    /** The version of the export's layout, written in its manifest. */
    public const FORMAT_VERSION = 2;

    /** Read once per export. */
    private DatabaseSchema $schema;

    /** @var array<string, array<int, string>> public ids by table, looked up once */
    private array $publicIds = [];

    /** @var list<array{name: string, sha256: string, rows: ?int}> what the manifest lists, in the order it was added */
    private array $entries = [];

    /** @var list<string> uploads whose stored file could not be found or reached */
    private array $missing = [];

    /** The rows left out, when the export leaves out former records. */
    private ?FormerRecords $former = null;

    public function __construct(private readonly CoreVersion $core, private readonly FileStorage $storage, private readonly ExportSchema $tables) {}

    /**
     * Builds the zip and stores it on the exports disk.
     *
     * @return string the zip's path on the exports disk
     *
     * @throws ExportCleared when the export was deleted before its zip was stored
     */
    public function build(Tenant $tenant, DataExport $export): string
    {
        $path = 'exports/'.$tenant->public_id.'/'.$export->public_id.'.zip';
        // Built in a temporary file, then stored on the exports disk, which may be S3.
        $local = tempnam(sys_get_temp_dir(), 'export');
        $zip = new ZipArchive;
        if ($zip->open($local, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        $this->schema = new DatabaseSchema;
        $owned = $this->tables->owned();
        $children = $this->tables->children();

        $rows = function (string $table) use ($tenant, $owned, $children): Builder {
            if ($owned->contains($table)) {
                return DB::table($table)->where(fn ($q) => $q->where('tenant_id', $tenant->getKey())
                    ->when(in_array($table, self::SHARED, true), fn ($q) => $q->orWhereNull('tenant_id')));
            }
            // A child row is the company's when it points at one of its rows and every key it fills points into the company
            // or at a built in row, or when its owner column names the company.
            $linked = function (Builder $query) use ($table, $children, $tenant) {
                $ours = fn (array $key) => DB::table($key['foreign_table'])->where('tenant_id', $tenant->getKey())->select($key['foreign_columns'][0]);
                $query->where(function (Builder $q) use ($table, $children, $ours) {
                    foreach ($children[$table] as $key) {
                        $q->orWhereIn($key['columns'][0], $ours($key));
                    }
                });
                foreach ($children[$table] as $key) {
                    $query->where(fn (Builder $q) => $q->whereNull($key['columns'][0])->orWhereIn($key['columns'][0], $ours($key))
                        ->when(in_array($key['foreign_table'], self::SHARED, true), fn (Builder $q) => $q->orWhereIn($key['columns'][0],
                            DB::table($key['foreign_table'])->whereNull('tenant_id')->select($key['foreign_columns'][0]))));
                }
            };
            $owner = $this->tables->owner($table);

            return DB::table($table)->where(fn (Builder $q) => $q->where($linked)
                ->when($owner, fn (Builder $q) => $q->orWhere($owner, $tenant->getKey())));
        };
        if ($export->leave_out_former) {
            $this->former = new FormerRecords($this->tables, $rows);
            $this->former->find();
        }

        $written = [];
        foreach ([...$owned->all(), ...$children->keys()->all()] as $table) {
            $query = $rows($table);
            $this->former?->exclude($query, $table);
            if ($this->write($zip, $table, $query)) {
                $written[] = $table;
            }
        }

        $copies = [];

        try {
            if ($export->include_files) {
                $copies = $this->uploads($zip, $tenant);
            }
            $this->add($zip, 'README.txt', $this->readme($tenant, $written, $export->include_files));
            $zip->addFromString('manifest.json', $this->manifest());
            $zip->close();
        } finally {
            array_map(fn (string $copy) => @unlink($copy), $copies);
        }

        try {
            // By key alone, so the check holds whether or not a company is current.
            if (! DataExport::withoutGlobalScope(TenantScope::class)->whereKey($export->getKey())->exists()) {
                throw new ExportCleared;
            }
            $stream = fopen($local, 'r');
            Storage::disk('exports')->put($path, $stream);
        } finally {
            is_resource($stream ?? null) && fclose($stream);
            @unlink($local);
        }

        return $path;
    }

    /** One table as CSV; false when it has no rows for this company. */
    private function write(ZipArchive $zip, string $table, $query): bool
    {
        $columns = collect($this->schema->columns($table));
        $plan = $this->tables->plan($table);
        if ($plan->isEmpty()) {
            return false;
        }

        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, $plan->map(fn ($p) => $p[2])->values()->all(), escape: '');
        $count = 0;
        foreach ($query->orderBy($columns->contains('id') ? 'id' : $columns->first())->cursor() as $row) {
            $row = $this->former ? $this->emptyLinks($table, $plan, (array) $row) : (array) $row;
            fputcsv($stream, $plan->map(fn ($p, $column) => match ($p[0]) {
                'keep' => CsvCell::safe(in_array($table.'.'.$column, self::DECRYPTED, true) ? $this->decrypted($row[$column]) : $row[$column]),
                'ref' => $this->publicId($p[1], $row[$column]),
                'morph' => $this->morphPublicId($row[$p[1]] ?? null, $row[$column]),
            })->values()->all(), escape: '');
            $count++;
        }
        if ($count === 0) {
            fclose($stream);

            return false;
        }
        rewind($stream);
        $this->add($zip, $table.'.csv', stream_get_contents($stream), $count);
        fclose($stream);

        return true;
    }

    /**
     * The row with its links to left out records set to null; a polymorphic link loses its type as well, and a location its
     * Employee field values that name one.
     *
     * @param  Collection<string, array{0: 'keep'|'ref'|'morph', 1: ?string, 2: string}>  $plan
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function emptyLinks(string $table, Collection $plan, array $row): array
    {
        foreach ($plan as $column => [$kind, $target]) {
            if ($kind === 'ref' && $this->former->empties($table, $column, $target, $row[$column])) {
                $row[$column] = null;
            }
            if ($kind === 'morph' && $this->former->empties($table, $column, FormerRecords::tableOf($row[$target] ?? null), $row[$column])) {
                $row[$column] = $row[$target] = null;
            }
        }
        if ($table === 'locations') {
            $row['custom'] = $this->former->emptyEmployeeFields($row['custom']);
        }

        return $row;
    }

    /** The plain text of an encrypted cell; null when this install's keys cannot read it. */
    private function decrypted(?string $value): ?string
    {
        try {
            return $value === null ? null : Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    private function add(ZipArchive $zip, string $name, string $contents, ?int $rows = null): void
    {
        $zip->addFromString($name, $contents);
        $this->entries[] = ['name' => $name, 'sha256' => hash('sha256', $contents), 'rows' => $rows];
    }

    /**
     * @return list<string> the local copies, which must outlive the zip being closed
     */
    private function uploads(ZipArchive $zip, Tenant $tenant): array
    {
        $files = DB::table('files')->join('file_versions', 'file_versions.id', '=', 'files.current_version_id')
            ->where('files.tenant_id', $tenant->getKey())->where('file_versions.tenant_id', $tenant->getKey())
            ->whereNull('files.content_deleted_at')->whereNotNull('file_versions.path')
            ->orderBy('files.id')->select('files.public_id', 'file_versions.storage', 'file_versions.path');
        $attachments = DB::table('doc_attachments')->where('tenant_id', $tenant->getKey())
            ->orderBy('id')->select('public_id', DB::raw("'".FileStorage::PLATFORM."' as storage"), 'path');

        $copies = [];
        $disks = [];
        foreach ([$files, $attachments] as $query) {
            foreach ($query->cursor() as $upload) {
                try {
                    $disk = $disks[$upload->storage] ??= $this->storage->disk($upload->storage, $tenant);
                } catch (HttpExceptionInterface) {
                    $this->missing[] = $upload->public_id;   // own storage no longer connected or reachable

                    continue;
                }
                $stream = $disk->exists($upload->path) ? $disk->readStream($upload->path) : null;
                if (! is_resource($stream)) {
                    $this->missing[] = $upload->public_id;

                    continue;
                }
                $copies[] = $copy = tempnam(sys_get_temp_dir(), 'export-file');
                $out = fopen($copy, 'w');
                stream_copy_to_stream($stream, $out);
                fclose($out);
                fclose($stream);

                $name = 'files/'.$upload->public_id;
                $zip->addFile($copy, $name);
                $this->entries[] = ['name' => $name, 'sha256' => hash_file('sha256', $copy), 'rows' => null];
            }
        }

        return $copies;
    }

    private function manifest(): string
    {
        $manifest = ['format_version' => self::FORMAT_VERSION, 'tekstacks_version' => $this->core->version, 'files' => $this->entries];
        if ($this->former) {
            // An empty list is left out: decoded and encoded again it would read [] where {} was hashed.
            $manifest += ['former_left_out' => true, ...array_filter(['links_emptied' => $this->former->emptied()])];
        }
        $manifest['sha256'] = hash('sha256', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    private function publicId(string $table, mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }
        $this->publicIds[$table] ??= [];

        return $this->publicIds[$table][$id] ??= DB::table($table)->where('id', $id)->value('public_id');
    }

    /** A polymorphic pointer (subject, causer) as the target's public id, when it has one. */
    private function morphPublicId(?string $type, mixed $id): ?string
    {
        $class = $type ? (Relation::getMorphedModel($type) ?? $type) : null;
        if (! $class || ! class_exists($class) || $id === null) {
            return null;
        }
        $table = (new $class)->getTable();

        return $this->schema->hasColumn($table, 'public_id') ? $this->publicId($table, $id) : null;
    }

    /** @param  list<string>  $tables */
    private function readme(Tenant $tenant, array $tables, bool $withFiles): string
    {
        $files = $withFiles
            ? "Uploaded files and documentation attachments are in files/, each named by its public id (fil_... or\n"
                ."att_...); files.csv, file_versions.csv and doc_attachments.csv give their names and details.\n"
                .($this->missing ? 'These could not be read from storage and are not included: '.implode(', ', $this->missing).".\n" : '')
            : "Uploaded files themselves are not included, only their details.\n";
        $former = $this->former
            ? "Former records were left out: people who left, disposed equipment, and canceled, decommissioned and archived\n"
                ."records, with the rows that belong to them. A link to one is empty, and manifest.json counts them.\n"
            : '';

        return "TekStacks export for {$tenant->name}\nMade ".now()->toDayDateTimeString()." UTC\n\n"
            ."One CSV file per kind of record. Each record is named by its public id (such as ast_...),\n"
            ."and a column that points at another record (such as location_id) holds that record's public id.\n"
            .$files.$former."License keys are in licenses.csv in plain text. Passwords, tokens and other secrets are never exported.\n".app(ExportRegistry::class)->readmeSections($tenant, $tables)
            ."\nFiles:\n".implode("\n", array_map(fn ($t) => "  {$t}.csv", $tables))."\n"
            ."\nmanifest.json lists every other file in this export with its SHA-256 and row count, and its sha256\n"
            ."is the SHA-256 of the manifest without that field. A file changed after the export no longer matches.\n";
    }
}

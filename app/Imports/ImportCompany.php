<?php

namespace App\Imports;

use App\Actions\SeedTenantRoles;
use App\Actions\SeedTenantStatuses;
use App\Assets\Lifecycle;
use App\Audit\Audit;
use App\Auth\Permissions;
use App\Exports\ExportSchema;
use App\Models\DeviceModel;
use App\Models\Link;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CompanyCreatedRegistry;
use App\Tenancy\CompanyDeleter;
use App\Tenancy\OrganizationScope;
use App\Tenancy\SharedOrTenantScope;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantResolver;
use App\Tenancy\TenantScope;
use App\Writes\Conflict;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Facades\CauserResolver;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use ZipArchive;

/**
 * The archive is untrusted: every record is written by the class a person's form writes it with, as the importing
 * Admin, and keys, the company and roles never come from it.
 */
final class ImportCompany
{
    private const ID = '/^[a-z]{2,4}_[abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789]{10}$/D';

    /** @var array<string, string> */
    private const NOT_IMPORTED = [
        'roles' => 'Roles and permissions are set in the new company: you are its Admin, and everyone else starts as a Viewer.',
        'model_has_roles' => 'Roles and permissions are set in the new company: you are its Admin, and everyone else starts as a Viewer.',
        'model_has_permissions' => 'Roles and permissions are set in the new company: you are its Admin, and everyone else starts as a Viewer.',
        'role_has_permissions' => 'Roles and permissions are set in the new company: you are its Admin, and everyone else starts as a Viewer.',
        'activity_log' => 'The activity log is not imported. The new company\'s log starts with the import.',
        'api_tokens' => 'API tokens are made again in the new company.',
        'file_shares' => 'Share links are made again in the new company.',
        'file_share_opens' => 'Share links are made again in the new company.',
        'phone_hand_offs' => 'Links that finish a task on a phone expire, so they are not imported.',
        'doc_upload_requests' => 'Document upload links expire, so they are not imported.',
        'doc_upload_request_pages' => 'Document upload links expire, so they are not imported.',
        'inbox_messages' => 'Notifications are not imported.',
        'user_notifications' => 'Notifications are not imported.',
        'doc_page_revisions' => 'Revisions are not imported: each page comes in with its current text. Earlier versions stay in the export zip.',
    ];

    private const ADD_ON = 'This is add-on data. An add-on\'s records need that add-on\'s own import, so they are not imported.';

    private const NO_WRITER = 'TekStacks cannot add this kind of record from an export yet, so it is not imported.';

    private ImportReport $report;

    private ImportLinks $links;

    private RecordWriters $writers;

    private Tenant $tenant;

    private User $admin;

    /** @var list<string> tables in the order they are read */
    private array $order = [];

    /** @var array<string, true> tables read so far */
    private array $done = [];

    /** @var list<array{table: string, model: Model, column: string, target: string, publicId: string}> */
    private array $deferred = [];

    /** @var array<string, array<string, bool>> */
    private array $nullable = [];

    /** @var array<string, Collection<string, array{0: 'keep'|'ref'|'morph', 1: ?string, 2: string}>> */
    private array $steps = [];

    /** @var array<string, ?array<string, mixed>> */
    private array $specs = [];

    public function __construct(
        private readonly CheckArchive $check,
        private readonly ExportSchema $exportSchema,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * $input is the person importing, who becomes the company's Admin, and the company's name and address, already
     * validated by the caller.
     *
     * @param  array{company: string, subdomain: string, name: string, email: string, password: string, timezone?: ?string, trial_plan?: ?string, verified?: bool}  $input
     *
     * @throws ImportRefused when the archive cannot be imported; nothing is left behind
     */
    public function __invoke(string $path, array $input): ImportReport
    {
        if (app(TenantResolver::class) instanceof SingleTenantResolver && Tenant::query()->exists()) {
            throw new ImportRefused('A company already exists, so this TekStacks cannot import another.');
        }
        $archive = ($this->check)($path);

        $this->report = new ImportReport;
        $this->links = new ImportLinks;
        $this->stage($input);
        $this->writers = new RecordWriters($this->admin, $this->links, $this->report);

        try {
            CauserResolver::setCauser($this->admin);
            $this->tenancy->run($this->tenant, function () use ($path, $archive) {
                $this->plan($archive);
                if (! in_array('doc_spaces', $this->order, true)) {
                    $this->writers->makeSpacesOfFolders();
                }
                $this->report->formerLeftOut = $archive->formerLeftOut;
                foreach (array_intersect_key($archive->linksEmptied, array_flip($this->order)) as $table => $columns) {
                    array_map(fn (string $column, int $count) => $this->report->emptied($table, $column, $count), array_keys($columns), $columns);
                }
                $zip = new ZipArchive;
                if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                    throw new ImportRefused('This file is not a TekStacks export zip.');
                }

                $files = new ArchiveFiles($zip, $archive);
                $photos = [
                    ...(in_array('file_subjects', $this->order, true) ? $this->photos($zip, 'file_subjects', 'file_id', $archive->hashes['file_subjects.csv'] ?? '', 'subject_type') : []),
                    ...(in_array('locations', $this->order, true) ? $this->photos($zip, 'locations', 'image_file_id', $archive->hashes['locations.csv'] ?? '') : []),
                ];
                $this->writers->readFilesFrom($files, $photos);
                $this->writers->placeFrom([
                    'vlans' => $this->pairs($zip, 'location_vlan', 'vlan_id', 'location_id', $archive->hashes['location_vlan.csv'] ?? ''),
                    'subnets' => $this->pairs($zip, 'location_subnet', 'subnet_id', 'location_id', $archive->hashes['location_subnet.csv'] ?? ''),
                ]);

                try {
                    foreach ($this->order as $table) {
                        $this->table($zip, $table, $archive->hashes[$table.'.csv'] ?? '');
                        $this->done[$table] = true;
                    }
                } finally {
                    $files->cleanUp();
                    $zip->close();
                }
                $this->finish();
            });
        } catch (Throwable $e) {
            app(CompanyDeleter::class)->delete($this->tenant, 'The import did not finish.');

            throw $e instanceof ImportRefused ? new ImportStopped($e->getMessage(), $this->report) : $e;
        } finally {
            CauserResolver::setCauser(null);
        }

        $this->report->tenant = $this->tenant->refresh();

        return $this->report;
    }

    private function stage(array $input): void
    {
        $tenant = new Tenant(['slug' => $input['subdomain'], 'name' => trim($input['company']), 'timezone' => ($input['timezone'] ?? null) ?: 'UTC']);
        $tenant->forceFill(['staged_at' => now(), 'settings' => ['lifecycle_years' => Lifecycle::suggestedYears(), 'trial_plan' => $input['trial_plan'] ?? null]])->save();
        $this->tenant = $tenant;

        try {
            $this->tenancy->run($tenant, function () use ($tenant, $input) {
                Organization::create(['name' => $tenant->name, 'slug' => Str::slug($tenant->name) ?: $tenant->slug]);
                $this->admin = User::create(['name' => trim($input['name']), 'email' => Str::lower(trim($input['email'])), 'password' => $input['password']]);
                if ($input['verified'] ?? false) {
                    $this->admin->forceFill(['email_verified_at' => now()])->save();
                }
                app(SeedTenantRoles::class)($tenant);
                app(SeedTenantStatuses::class)($tenant);
                app(CompanyCreatedRegistry::class)->runCreated($tenant);
                $this->admin->assignRole(Permissions::ADMIN);
            });
        } catch (Throwable $e) {
            app(CompanyDeleter::class)->delete($tenant, 'The import did not finish.');

            throw $e;
        }
    }

    private function plan(ArchiveReport $archive): void
    {
        foreach ($archive->ignoredTables as $table) {
            $this->report->skipped[$table] = self::ADD_ON;
        }
        foreach ($archive->ignoredColumns as $table => $columns) {
            array_map(fn (string $column) => $this->report->ignore($table, $column), $columns);
        }
        $tables = [];
        foreach ($archive->tables as $table) {
            $reason = self::NOT_IMPORTED[$table] ?? match (true) {
                in_array($table, $this->packageTables(), true) => self::ADD_ON,
                $this->spec($table) === null => self::NO_WRITER,
                default => null,
            };
            if ($reason !== null) {
                $this->report->skipped[$table] = $reason;
            } else {
                $tables[$table] = true;
            }
        }

        // A row that must point at a record this import leaves out cannot be written, so its table is left out too.
        do {
            $changed = false;
            foreach (array_keys($tables) as $table) {
                foreach ($this->refs($table) as $column => $target) {
                    if (isset($this->report->skipped[$target]) && ! $this->nullable($table, $column)) {
                        unset($tables[$table]);
                        $this->report->skipped[$table] = "It points at {$target}, which is not imported.";
                        $changed = true;

                        continue 2;
                    }
                }
            }
        } while ($changed);

        // Tables a row must point into come first, and tables of polymorphic links, whose targets only their rows name,
        // once nothing else is left. Optional links are kept where they can be; a cycle of them is broken at a table
        // that can set the link once its target is written.
        $left = array_keys($tables);
        sort($left);
        while ($left !== []) {
            $plain = array_filter($left, fn (string $table) => ! $this->hasMorphs($table));
            $waits = fn (string $table, bool $required) => array_unique(array_intersect([
                ...array_filter($this->refs($table), fn (string $column) => ! $required || ! $this->nullable($table, $column), ARRAY_FILTER_USE_KEY),
                ...($this->spec($table)['after'] ?? []),
                ...($this->steps($table)->has('organization_id') ? ['organizations'] : []),
                ...($this->hasMorphs($table) ? array_filter($plain, fn (string $other) => ! in_array($table, $this->refs($other), true)) : []),
            ], array_diff($left, [$table])));
            $next = collect($left)->sortBy(fn (string $table) => sprintf('%05d %d %d %05d %s', count($waits($table, true)), $waits($table, false) === [] ? 0 : 1,
                isset($this->spec($table)['update']) ? 0 : 1, count($waits($table, false)), $table))->first();
            $this->order[] = $next;
            $left = array_values(array_diff($left, [$next]));
        }
    }

    private function hasMorphs(string $table): bool
    {
        return $this->steps($table)->only($this->spec($table)['columns'])->contains(fn ($p) => $p[0] === 'morph');
    }

    private function spec(string $table): ?array
    {
        return array_key_exists($table, $this->specs) ? $this->specs[$table] : ($this->specs[$table] = $this->writers->for($table));
    }

    /**
     * An add-on's tables are the ones its own migrations create. Its records are left to that add-on's own import, so
     * a company without the add-on never receives rows it has nowhere to use.
     *
     * @return list<string>
     */
    private function packageTables(): array
    {
        $core = realpath(database_path('migrations'));
        $tables = [];
        foreach (app('migrator')->paths() as $path) {
            if (realpath($path) === $core) {
                continue;
            }
            foreach (glob($path.'/*.php') ?: [] as $file) {
                preg_match_all("/Schema::create\\('([a-z0-9_]+)'/", (string) file_get_contents($file), $matches);
                array_push($tables, ...$matches[1]);
            }
        }

        return $tables;
    }

    /** @return array<string, string> the target table of each column the writer takes that points at another row */
    private function refs(string $table): array
    {
        return $this->steps($table)->only(array_diff($this->spec($table)['columns'] ?? [], $this->spec($table)['raw'] ?? []))
            ->filter(fn ($p) => $p[0] === 'ref')->map(fn ($p) => $p[1])->all();
    }

    private function nullable(string $table, string $column): bool
    {
        return $this->columnsOf($table)[$column] ?? true;
    }

    /** @return array<string, bool> whether each column is nullable, read once per table */
    private function columnsOf(string $table): array
    {
        return $this->nullable[$table] ??= collect(Schema::getColumns($table))->mapWithKeys(fn (array $c) => [$c['name'] => (bool) $c['nullable']])->all();
    }

    /** @return Collection<string, array{0: 'keep'|'ref'|'morph', 1: ?string, 2: string}> the export's plan for the table, read once */
    private function steps(string $table): Collection
    {
        return $this->steps[$table] ??= $this->exportSchema->importPlan($table);
    }

    private function table(ZipArchive $zip, string $table, string $sha256): void
    {
        $this->copy($zip, $table, $sha256, fn (string $copy) => $this->rows($table, $copy));
    }

    /**
     * The public ids $table.csv names in $fileColumn as a record's photo or image. A row whose $typeColumn names a record
     * that takes files of any type is not a photo.
     *
     * @return array<string, true>
     */
    private function photos(ZipArchive $zip, string $table, string $fileColumn, string $sha256, ?string $typeColumn = null): array
    {
        $photos = [];
        $this->copy($zip, $table, $sha256, function (string $copy) use (&$photos, $fileColumn, $typeColumn) {
            $in = fopen($copy, 'r');
            $header = fgetcsv($in, null, ',', '"', '') ?: [];
            [$column, $type] = [array_search($fileColumn, $header, true), array_search($typeColumn, $header, true)];
            while ($column !== false && ($cells = fgetcsv($in, null, ',', '"', '')) !== false) {
                if (is_string($cells[$column] ?? null) && $cells[$column] !== '' && ! ($type !== false && RecordWriters::takesAnyFile((string) ($cells[$type] ?? '')))) {
                    $photos[$cells[$column]] = true;
                }
            }
            fclose($in);
        });

        return $photos;
    }

    /**
     * A link table's rows, read ahead of the records they join: each public id in $keyColumn with the public ids
     * $valueColumn names beside it. Nothing when the import does not read the table.
     *
     * @return array<string, list<string>>
     */
    private function pairs(ZipArchive $zip, string $table, string $keyColumn, string $valueColumn, string $sha256): array
    {
        if (! in_array($table, $this->order, true)) {
            return [];
        }
        $pairs = [];
        $this->copy($zip, $table, $sha256, function (string $copy) use (&$pairs, $keyColumn, $valueColumn) {
            $in = fopen($copy, 'r');
            $header = fgetcsv($in, null, ',', '"', '') ?: [];
            [$key, $value] = [array_search($keyColumn, $header, true), array_search($valueColumn, $header, true)];
            while ($key !== false && $value !== false && ($cells = fgetcsv($in, null, ',', '"', '')) !== false) {
                if (is_string($cells[$key] ?? null) && is_string($cells[$value] ?? null) && $cells[$key] !== '' && $cells[$value] !== '') {
                    $pairs[$cells[$key]][] = $cells[$value];
                }
            }
            fclose($in);
        });

        return $pairs;
    }

    /** @param  Closure(string): void  $use  given the path of a checked copy of the table's CSV */
    private function copy(ZipArchive $zip, string $table, string $sha256, Closure $use): void
    {
        $name = $table.'.csv';
        $stat = $zip->statName($name, ZipArchive::FL_UNCHANGED);
        if ($stat === false) {
            throw new ImportRefused("This archive's {$name} cannot be read. Export it again.");
        }
        $copy = tempnam(sys_get_temp_dir(), 'import');
        $out = fopen($copy, 'w');
        $hash = hash_init('sha256');

        try {
            ArchiveMember::read($zip, $name, ['index' => $stat['index'], 'size' => $stat['size']], function (string $chunk) use ($out, $hash) {
                hash_update($hash, $chunk);
                fwrite($out, $chunk);
            });
            fclose($out);
            if (! hash_equals($sha256, hash_final($hash))) {
                throw new ImportRefused('This archive was changed after it was exported. Export it again.');
            }
            $use($copy);
        } finally {
            is_resource($out) && fclose($out);
            @unlink($copy);
        }
    }

    private function rows(string $table, string $file): void
    {
        $in = fopen($file, 'r');
        $header = fgetcsv($in, null, ',', '"', '');
        if (! is_array($header) || count(array_unique($header)) !== count($header)) {
            fclose($in);

            throw new ImportRefused("This archive's {$table}.csv names a column twice or has no header. Export it again.");
        }
        $columns = $this->columns($table, $header);
        $cap = config('import.rows.tables.'.$table) ?? config('import.rows.default');
        $this->report->imported[$table] = 0;

        try {
            $parent = $this->spec($table)['parents'] ?? null;
            $read = $parent !== null && in_array($parent, $header, true) && in_array('public_id', $header, true)
                ? ParentsFirst::rows($in, array_search('public_id', $header, true), array_search($parent, $header, true), fn (int $row) => $this->underCap($table, $cap, $row))
                : $this->inFileOrder($in, $table, $cap);
            foreach ($read as $row => $cells) {
                try {
                    if (count($cells) !== count($header)) {
                        throw new CellRefused('The row has '.count($cells).' cells where the header names '.count($header).'.');
                    }
                    if ($this->row($table, $columns, array_combine($header, array_map('strval', $cells)))) {
                        $this->report->imported[$table]++;
                    }
                } catch (RowLeftOut $leftOut) {
                    $this->report->leaveOut($table, $leftOut->getMessage());
                } catch (CellRefused $refused) {
                    $this->report->refuse($table, $row, $refused->getMessage());
                    if (count($this->report->refused) >= config('import.refused_rows')) {
                        throw new ImportRefused(Number::format(config('import.refused_rows')).' rows were refused, so the import stopped. Nothing was imported.');
                    }
                }
            }
        } finally {
            fclose($in);
        }
    }

    /**
     * The file's rows as they come, keyed by row number.
     *
     * @param  resource  $in
     * @return \Generator<int, list<?string>>
     */
    private function inFileOrder($in, string $table, int $cap): \Generator
    {
        $row = 1;
        while (($cells = fgetcsv($in, null, ',', '"', '')) !== false) {
            $row++;
            $this->underCap($table, $cap, $row);
            if ($cells !== [null]) {
                yield $row => $cells;
            }
        }
    }

    private function underCap(string $table, int $cap, int $row): void
    {
        if ($row - 1 > $cap) {
            throw new ImportRefused("This archive's {$table}.csv holds more than the ".Number::format($cap).' rows an import accepts for that table.');
        }
    }

    /**
     * The header's columns the table's writer takes, with what each is. Every other column is left out, and not reported:
     * the file never sets a key, the company, a role or anything a person's form does not.
     *
     * @param  list<string>  $header
     * @return array<string, array{0: 'keep'|'ref'|'morph'|'raw', 1: ?string}>
     */
    private function columns(string $table, array $header): array
    {
        $plan = $this->steps($table);
        $spec = $this->spec($table);
        $columns = [];
        foreach ($header as $column) {
            $step = $plan->get($column);
            if ($step === null) {
                continue;   // reported by the check already
            }
            if ($column === 'public_id') {
                continue;
            }
            if (! in_array($column, $spec['columns'], true) && ! ($step[0] === 'keep' && in_array($column, $this->morphTypes($table), true))) {
                continue;
            }
            $columns[$column] = in_array($column, $spec['raw'] ?? [], true) ? ['raw', null] : [$step[0], $step[1]];
        }

        return $columns;
    }

    /** @return list<string> the type columns of the polymorphic links the writer takes */
    private function morphTypes(string $table): array
    {
        return $this->steps($table)->only($this->spec($table)['columns'])->filter(fn ($p) => $p[0] === 'morph')->map(fn ($p) => $p[1])->values()->all();
    }

    /**
     * @param  array<string, array{0: 'keep'|'ref'|'morph'|'raw', 1: ?string}>  $columns
     * @param  array<string, string>  $cells
     * @return bool whether a record was written
     */
    private function row(string $table, array $columns, array $cells): bool
    {
        $publicId = $cells['public_id'] ?? '';
        if ($publicId !== '' && ! preg_match(self::ID, $publicId)) {
            throw new CellRefused('public_id is not a TekStacks id.');
        }
        if ($publicId !== '' && $this->links->has($table, $publicId)) {
            throw new CellRefused('public_id names a record this file already gave.');
        }
        // Writers put a record in the organization being written, so a client's row must stop here even when its
        // writer never reads organization_id.
        if (($reason = $this->links->leftOut('organizations', $cells['organization_id'] ?? null)) !== null) {
            if ($publicId !== '') {
                $this->links->leaveOut($table, $publicId, $reason);
            }

            throw new RowLeftOut($reason);
        }

        $values = [];
        $later = [];
        foreach ($columns as $column => [$kind, $target]) {
            $values[$column] = match ($kind) {
                'raw' => $cells[$column],
                'keep' => ImportText::cell($cells[$column]),
                'ref' => $this->link($table, $column, $target, $cells[$column], $later),
                'morph' => $this->morph($table, $column, $cells[$target] ?? '', $cells[$column]),
            };
        }
        foreach ($this->morphTypes($table) as $typeColumn) {
            unset($values[$typeColumn]);
        }

        $organization = isset($values['organization_id']) ? Organization::find($values['organization_id']) : null;
        if ($organization !== null) {
            $this->tenancy->useOrganization($organization);
        }

        try {
            $model = DB::transaction(fn () => $this->spec($table)['write']($values, $publicId));
        } catch (RowLeftOut $e) {
            if ($publicId !== '') {
                $this->links->leaveOut($table, $publicId, $e->getMessage());
            }

            throw $e;
        } catch (ValidationException $e) {
            throw new CellRefused(collect($e->errors())->flatten()->first() ?? 'The row is not valid.');
        } catch (Conflict|AuthorizationException $e) {
            throw new CellRefused($e->getMessage());
        } catch (QueryException|HttpExceptionInterface) {
            throw new CellRefused('The row could not be stored: it repeats another row, or breaks a rule of its table.');
        }

        if (! $model instanceof Model) {
            return true;
        }
        if ($publicId !== '') {
            $this->links->set($table, $publicId, (int) $model->getKey());
        }
        foreach ($later as $link) {
            $this->deferred[] = [...$link, 'table' => $table, 'model' => $model];
        }

        return true;
    }

    /** @param  list<array<string, mixed>>  $later */
    private function link(string $table, string $column, string $target, string $publicId, array &$later): ?int
    {
        $nullable = $this->nullable($table, $column);
        if ($target === 'tenants') {
            return null;
        }
        if ($publicId === '') {
            return $nullable ? null : throw new CellRefused("{$column} needs a value.");
        }
        if (($id = $this->links->id($target, $publicId)) !== null) {
            return $id;
        }
        if (($reason = $this->links->leftOut($target, $publicId)) !== null && (! $nullable || $column === 'organization_id')) {
            throw new RowLeftOut($reason);
        }
        if (($shared = $this->shared($target, $publicId)) !== null) {
            return $shared;
        }
        if ($nullable && in_array($target, $this->order, true) && ! isset($this->done[$target]) && isset($this->spec($table)['update'])) {
            $later[] = ['column' => $column, 'target' => $target, 'publicId' => $publicId];

            return null;
        }
        if (! $nullable) {
            throw new CellRefused("{$column} names no {$target} record in this export.");
        }
        $this->report->empty($table, $column);

        return null;
    }

    /**
     * A row every company shares, such as a built in asset type or a device library model, which no company's export
     * carries. Never another company's own row.
     */
    private function shared(string $table, string $publicId): ?int
    {
        $owner = match (true) {
            array_key_exists('tenant_id', $this->columnsOf($table)) => 'tenant_id',
            $table === 'device_models' => 'added_by_company_id',
            default => null,
        };
        if ($owner === null || ! array_key_exists('public_id', $this->columnsOf($table))) {
            return null;
        }
        $query = DB::table($table)->where('public_id', $publicId)->whereNull($owner);
        if ($table === 'device_models') {
            $query->where('library_status', DeviceModel::LISTED);
        }
        $id = $query->value('id');

        return $id === null ? null : (int) $id;
    }

    /** The record a polymorphic link names, when it is one this import wrote. */
    private function morph(string $table, string $column, string $type, string $publicId): ?Model
    {
        if ($type === '' || $publicId === '') {
            return null;
        }
        $class = Relation::getMorphedModel($type) ?? $type;
        $target = collect(RecordWriters::MODELS)->search($class);
        $id = $target === false ? null : $this->links->id($target, $publicId);
        if ($id === null) {
            $this->report->empty($table, $column);

            return null;
        }

        return $class::query()->withoutGlobalScopes([TenantScope::class, OrganizationScope::class, SharedOrTenantScope::class, Link::CLIENT_SCOPE])
            ->where('tenant_id', $this->tenant->getKey())->find($id);
    }

    private function finish(): void
    {
        foreach ($this->deferred as $link) {
            $id = $this->links->id($link['target'], $link['publicId']);
            if ($id === null) {
                $this->report->empty($link['table'], $link['column']);

                continue;
            }

            try {
                DB::transaction(fn () => $this->spec($link['table'])['update']($link['model']->fresh(), [$link['column'] => $id]));
            } catch (ValidationException|Conflict|AuthorizationException) {
                $this->report->empty($link['table'], $link['column']);
            }
        }

        $this->writers->linkLocationImages();
        $this->writers->finishSpaces();

        $this->tenant->forceFill(['staged_at' => null])->save();
        Audit::record('settings', 'company_imported', $this->tenant, ['report' => $this->report->toArray()]);
    }
}

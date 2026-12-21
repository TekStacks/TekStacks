<?php

namespace App\Imports;

final readonly class ArchiveReport
{
    /**
     * @param  list<string>  $tables  the known tables the archive has a .csv for
     * @param  list<string>  $uploads  the files/ members, uploaded files and documentation attachments
     * @param  list<string>  $ignoredTables  tables this TekStacks does not import, such as a Cloud only module's
     * @param  array<string, list<string>>  $ignoredColumns  columns a known table's header names that are not imported
     * @param  array<string, string>  $hashes  each listed member's SHA-256, by name
     * @param  bool  $formerLeftOut  whether the export left out former records
     * @param  array<string, array<string, int>>  $linksEmptied  links the export wrote empty because they named a former record, by table and column
     */
    public function __construct(
        public array $tables,
        public array $uploads,
        public array $ignoredTables,
        public array $ignoredColumns,
        public array $hashes = [],
        public bool $formerLeftOut = false,
        public array $linksEmptied = [],
    ) {}
}

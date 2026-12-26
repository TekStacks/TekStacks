<?php

namespace App\Imports;

/**
 * How a source signs in to a provider and reads what it holds there. Given a connection's credentials, it tests them
 * and fetches every record of each record type it yields, page by page. It only reads: what it fetches is handed to
 * the intake as incoming updates. It says how often a connection is synced on its own, and whether it only fills in
 * records already there.
 *
 * @api
 */
interface Adapter
{
    /** @return list<string> the record types it fetches, keys in RecordTypes, in the order a sync takes them */
    public function recordTypes(): array;

    /** @return int how many hours to wait between scheduled syncs of a connection, 24 to sync it daily */
    public function syncInterval(): int;

    /**
     * @return bool true when its rows only fill in fields of the records they match: a row that matches nothing is
     *              skipped, and nothing it leaves out is proposed as gone
     */
    public function updatesOnly(): bool;

    /**
     * Signs in with the credentials to check that they work.
     *
     * @param  array<string, string>  $credentials  a value for each credential the source names
     * @return string|null null when they work, else the provider's reason for refusing them
     *
     * @throws \Throwable when the provider cannot be reached
     */
    public function test(array $credentials): ?string;

    /**
     * Every record of the record type the provider holds, fetching one page at a time as they are read.
     *
     * @param  array<string, string>  $credentials  a value for each credential the source names
     * @return iterable<string, array<string, ?string>> each record's fields, keyed by the provider's own id for it
     *
     * @throws TryLater when the provider asks to slow down, so the sync is tried again later and not counted as failed
     * @throws Incomplete after the pages it read, when it cannot fetch the rest, so what it read is proposed and nothing
     *                    as gone
     * @throws \Throwable when the fetch fails, with a reason the connection shows once its credentials are hidden
     */
    public function fetch(array $credentials, string $recordType): iterable;
}

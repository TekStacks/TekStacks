<?php

namespace App\Billing;

use App\Features\Feature;
use App\Features\FeatureKey;
use App\Files\FileStorage;
use App\Files\RecordPhotos;
use App\Models\Tenant;
use App\Vault\Vault;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What a company keeps under each plan feature: counted for the warning before a
 * downgrade, and deleted by FeatureReaper 30 days after the plan stops including it. Counted straight from the tables,
 * without the tenant and client scopes, so it works for the system as well as on a page. A package's records under a
 * feature (OwnedData) are counted, deleted and their files removed beside the core's own.
 *
 * Deleting keeps the audit log (append only) and the company's equipment, people and locations: only the feature's
 * own records go, with whatever pointed at them (a task, a change target or a secret link on a deleted record), and
 * their stored files on TekStacks storage. Anything in the company's own bucket is theirs and stays there.
 */
final class FeatureData
{
    /** The core's features whose records are deleted after the grace period; packages add theirs (OwnedData). */
    public const PURGED = [
        Feature::Vault, Feature::Files, Feature::Documentation, Feature::Network, Feature::Services,
        Feature::Checklists, Feature::Licenses, Feature::ChangeLog, Feature::LabelTemplates,
    ];

    /**
     * @return list<FeatureKey> features whose records are deleted after the grace period; the others are switched off
     *                          at once and keep nothing
     */
    public static function purged(): array
    {
        return collect(self::PURGED)->merge(collect(self::owned()->all())->filter(fn (OwnedData $entry) => $entry->purges())->map(fn (OwnedData $entry) => $entry->feature))
            ->unique(fn (FeatureKey $feature) => $feature->value)->values()->all();
    }

    public static function purges(FeatureKey $feature): bool
    {
        return collect(self::purged())->contains(fn (FeatureKey $purged) => $purged->value === $feature->value);
    }

    /**
     * What the company has under $feature, as "noun => count" with zeros left out.
     *
     * @return array<string, int>
     */
    public static function counts(Tenant $tenant, FeatureKey $feature): array
    {
        $id = $tenant->getKey();
        $count = fn (string $table, ?callable $where = null) => (int) DB::table($table)->where('tenant_id', $id)->when($where, $where)->count();

        $counts = match ($feature) {
            Feature::Vault => ['secret' => $count('secrets'), 'config copy' => $count('device_configs')],
            Feature::Files => ['file and snippet' => $count('files'), 'share link' => $count('file_shares', fn ($q) => $q->whereNull('revoked_at'))],
            Feature::Documentation => ['page' => $count('doc_pages'), 'space' => $count('doc_spaces'), 'attachment' => $count('doc_attachments')],
            Feature::Network => ['rack' => $count('racks'), 'VLAN' => $count('vlans'), 'subnet' => $count('subnets'), 'IP address' => $count('ip_addresses'),
                'circuit' => $count('circuits'), 'private network' => $count('private_networks'), 'cable' => $count('connections'), 'power circuit' => $count('power_circuits'),
                'port' => (int) DB::table('ports')->whereIn('asset_id', DB::table('assets')->where('tenant_id', $id)->select('id'))->count()],
            Feature::Services => ['service' => $count('services')],
            Feature::Checklists => ['checklist' => $count('checklists'), 'checklist template' => $count('checklist_templates')],
            Feature::Licenses => ['product' => $count('software'), 'license' => $count('licenses')],
            Feature::ChangeLog => ['change' => $count('changes')],
            Feature::LabelTemplates => ['label template' => $count('label_templates')],
            Feature::OwnStorage => ['file in your bucket' => (int) DB::table('file_versions')->where('tenant_id', $id)->where('storage', FileStorage::OWN)->distinct()->count('file_id')],
            default => [],
        };
        foreach (self::owned()->for($feature) as $entry) {
            $counts = [...$counts, ...($entry->counts ? ($entry->counts)($tenant) : [])];
        }

        return array_filter($counts);
    }

    /** "12 secrets and 4 config copies"; null when there is nothing. */
    public static function sentence(array $counts): ?string
    {
        $parts = collect($counts)->map(fn (int $n, string $noun) => number_format($n).' '.self::plural($noun, $n))->values();

        return $parts->isEmpty() ? null : ($parts->count() === 1 ? $parts[0] : $parts->slice(0, -1)->implode(', ').' and '.$parts->last());
    }

    /** Whether there is anything under $feature to delete. */
    public static function has(Tenant $tenant, FeatureKey $feature): bool
    {
        return self::counts($tenant, $feature) !== [];
    }

    /**
     * Deletes everything under $feature for the company. The Vault goes through Vault::turnOff, as turning it off in
     * Settings does; the rest have no write class that works without the feature, so they are deleted here.
     *
     * @return array<string, int> what was there, as counts()
     */
    public function purge(Tenant $tenant, FeatureKey $feature): array
    {
        $counts = self::counts($tenant, $feature);
        if ($feature === Feature::Vault) {
            app(Vault::class)->turnOff(null, $tenant);
        }

        $id = (int) $tenant->getKey();
        $mine = fn (string $table) => DB::table($table)->where('tenant_id', $id);
        $ids = fn (string $table) => DB::table($table)->where('tenant_id', $id)->select('id');
        $blobs = match ($feature) {
            Feature::Files => $mine('file_versions')->where('storage', FileStorage::PLATFORM)->whereNotNull('path')->pluck('path'),
            Feature::Documentation => $mine('doc_attachments')->whereNotNull('path')->pluck('path'),
            default => collect(),
        };

        /** @var list<Builder> $deletes deepest first */
        $deletes = match ($feature) {
            Feature::Files => [$mine('file_share_opens'), $mine('file_shares'), $mine('file_subjects'),
                DB::table('change_files')->whereIn('file_id', $ids('files')), $mine('file_versions'), $mine('files')],
            Feature::Documentation => [$mine('doc_page_revisions'), $mine('doc_attachments'), $mine('doc_pages'), $mine('doc_spaces')],
            Feature::Network => [
                DB::table('port_vlan')->where(fn ($q) => $q->whereIn('port_id', DB::table('ports')->whereIn('asset_id', $ids('assets'))->select('id'))->orWhereIn('vlan_id', $ids('vlans'))),
                DB::table('ports')->whereIn('asset_id', $ids('assets')), DB::table('lags')->whereIn('asset_id', $ids('assets')),
                DB::table('power_feeds')->where(fn ($q) => $q->whereIn('power_circuit_id', $ids('power_circuits'))->orWhereIn('asset_id', $ids('assets'))),
                $mine('power_circuits'), $mine('connections'), $mine('ip_addresses'), $mine('ip_ranges'), $mine('subnets'), $mine('vlans'),
                $mine('circuits'), $mine('private_networks'), $mine('rack_items'), $mine('racks'),
            ],
            Feature::Services => [DB::table('service_subscribers')->whereIn('service_id', $ids('services')), $mine('services')],
            Feature::Checklists => [DB::table('checklist_items')->whereIn('checklist_id', $ids('checklists')), $mine('checklists'), $mine('checklist_templates')],
            Feature::Licenses => [DB::table('license_seats')->whereIn('license_id', $ids('licenses')), DB::table('license_subscribers')->whereIn('license_id', $ids('licenses')),
                $mine('licenses'), $mine('software')],
            Feature::ChangeLog => [$mine('change_targets'), $mine('change_files'), $mine('changes')],
            Feature::LabelTemplates => [$mine('label_templates')],
            default => [],
        };
        $owned = self::owned()->for($feature);
        foreach ($owned as $entry) {
            $deletes = [...$deletes, ...array_map($mine, $entry->tables)];
        }
        if ($deletes !== []) {
            $this->delete($feature, $deletes, $mine, $id);
        }

        foreach ($owned as $entry) {
            if ($entry->files) {
                ($entry->files)($tenant);
            }
        }

        foreach ($blobs->unique() as $path) {
            try {
                Storage::disk('attachments')->delete([$path, RecordPhotos::thumb($path)]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $counts;
    }

    /** @param  list<Builder>  $deletes  deepest first */
    private function delete(FeatureKey $feature, array $deletes, callable $mine, int $id): void
    {
        DB::transaction(function () use ($feature, $deletes, $mine, $id) {
            Schema::disableForeignKeyConstraints();
            try {
                // What stays loses its pointer into what goes, where the database would have set it null.
                if ($feature === Feature::Network) {
                    $mine('assets')->where(fn ($q) => $q->whereNotNull('rack_id')->orWhereNotNull('shelf_id'))->update(['rack_id' => null, 'shelf_id' => null, 'rack_u' => null]);
                }
                if ($feature === Feature::Files) {
                    $mine('locations')->whereNotNull('image_file_id')->update(['image_file_id' => null]);
                }
                if ($feature === Feature::ChangeLog) {
                    $mine('device_configs')->whereNotNull('change_id')->update(['change_id' => null]);
                }
                foreach ($deletes as $query) {
                    $query->delete();
                }
                $this->forgetLinksToDeleted($id);
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
    }

    /** Tasks, change targets, secret links, file subjects and checklists that pointed at a record no longer there. */
    private function forgetLinksToDeleted(int $tenantId): void
    {
        foreach (['tasks' => 'subject', 'change_targets' => 'subject', 'secret_links' => 'linkable', 'file_subjects' => 'subject', 'checklists' => 'subject'] as $table => $morph) {
            foreach (DB::table($table)->where('tenant_id', $tenantId)->whereNotNull("{$morph}_type")->distinct()->pluck("{$morph}_type") as $type) {
                if (! is_string($type) || ! class_exists($type) || ! is_subclass_of($type, Model::class)) {
                    continue;
                }
                $target = (new $type)->getTable();
                DB::table($table)->where('tenant_id', $tenantId)->where("{$morph}_type", $type)
                    ->whereNotIn("{$morph}_id", DB::table($target)->select('id'))->delete();
            }
        }
    }

    private static function owned(): OwnedDataRegistry
    {
        return app(OwnedDataRegistry::class);
    }

    private static function plural(string $noun, int $n): string
    {
        if ($n === 1) {
            return $noun;
        }

        foreach (self::owned()->all() as $entry) {
            if (isset($entry->plurals[$noun])) {
                return $entry->plurals[$noun];
            }
        }

        return match ($noun) {
            'file and snippet' => 'files and snippets',
            'config copy' => 'config copies',
            'file in your bucket' => 'files in your bucket',
            default => str($noun)->plural()->toString(),
        };
    }
}

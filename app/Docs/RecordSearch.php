<?php

namespace App\Docs;

use App\Features\Feature;
use App\Models\Asset;
use App\Models\Change;
use App\Models\DocPage;
use App\Models\Employee;
use App\Models\File;
use App\Models\Location;
use App\Models\User;
use App\Models\VirtualMachine;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The editor's "link to a record" search: pages, equipment, people, locations, virtual machines, and files and changes
 * where the role and plan allow, in the current client, with the company's own pages last. Each result carries the name
 * to write between [[ ]], offered only when References resolves that name back to the same record, so an inserted link
 * always goes where it was pointed. Records travel by public id; no integer key reaches the browser.
 */
final class RecordSearch
{
    public const PER_KIND = 5;

    /**
     * @return list<array{id: string, kind: string, label: string, detail: ?string, insert: string}>
     */
    public function for(User $user, string $term): array
    {
        $term = trim($term);
        if ($term === '' || mb_strlen($term) > 120) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $matching = fn (Builder $query, array $columns) => $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', $like);
            }
        })->limit(self::PER_KIND * 2);
        $tenant = app(Tenancy::class)->tenant();

        $readsPages = $user->can('docs.view') && $tenant->hasFeature(Feature::Documentation);
        $pages = fn (Builder $query) => $matching($query, ['title'])->orderBy('title')->get(['id', 'public_id', 'organization_id', 'title'])
            ->map(fn (DocPage $p) => [$p, [$p->title], $p->readFrom()?->name]);

        $kinds = [
            'Page' => $readsPages ? fn () => $pages(DocPage::active()->ownedHere()) : null,
            'Equipment' => $user->can('assets.view') ? fn () => $matching(Asset::query()->whereNotNull('asset_tag')->with(['type', 'manufacturer']), ['asset_tag', 'name', 'serial_number', 'model'])
                ->orderBy('asset_tag')->get()
                ->map(fn (Asset $a) => [$a, [$a->asset_tag], implode(' · ', array_filter([$a->name, trim(($a->manufacturer?->name ?? '').' '.($a->model ?? '')) ?: $a->type?->name])) ?: null]) : null,
            'Person' => $user->can('employees.view') ? fn () => $matching(Employee::query(), ['name', 'email'])
                ->orderByDesc('account_enabled')->orderBy('name')->get()
                ->map(fn (Employee $e) => [$e, array_filter([$e->name, $e->email]), implode(' · ', array_filter([$e->job_title, $e->email])) ?: null]) : null,
            'Location' => fn () => $matching(Location::query(), ['name'])
                ->orderBy('name')->get()
                ->map(fn (Location $l) => [$l, [$l->name], $l->archived_at ? 'Archived' : null]),
            'Virtual machine' => $user->can('network.view') ? fn () => $matching(VirtualMachine::query(), ['name', 'hostname'])
                ->orderBy('name')->get()
                ->map(fn (VirtualMachine $vm) => [$vm, [$vm->name], implode(' · ', array_filter([$vm->osLine(), $vm->isDecommissioned() ? 'Decommissioned' : null])) ?: null]) : null,
            'File' => $user->can('files.view') && $tenant->hasFeature(Feature::Files) ? fn () => $matching(File::active(), ['name'])
                ->orderBy('name')->get()
                ->map(fn (File $f) => [$f, [$f->name], $f->isSnippet() ? 'Snippet' : 'Upload']) : null,
            'Change' => $user->can('changes.view') && $tenant->hasFeature(Feature::ChangeLog) ? fn () => $matching(Change::query(), ['title'])
                ->orderByDesc('id')->get()
                ->map(fn (Change $c) => [$c, [$c->title], $c->statusLabel()]) : null,
            'Company page' => $readsPages ? fn () => $pages(DocPage::active()->notOwnedHere()) : null,
        ];

        $results = [];
        foreach (array_filter($kinds) as $kind => $find) {
            $found = 0;
            foreach ($find() as [$record, $names, $detail]) {
                // The first name that links back here; a record no name reaches (a duplicate title) is left out.
                $name = collect($names)->first(fn (string $name) => $this->linksTo($name, $record));
                if ($name === null) {
                    continue;
                }
                $results[] = ['id' => $record->public_id, 'kind' => $record instanceof DocPage ? 'Page' : $kind, 'label' => $record instanceof Employee ? $record->name : $name, 'detail' => $detail, 'insert' => $name];
                if (++$found === self::PER_KIND) {
                    break;
                }
            }
        }

        return $results;
    }

    private function linksTo(string $name, Model $record): bool
    {
        $name = trim($name);

        return $name !== '' && mb_strlen($name) <= 120 && ! preg_match('/[\[\]\n]/', $name) && References::resolve($name)?->is($record) === true;
    }
}

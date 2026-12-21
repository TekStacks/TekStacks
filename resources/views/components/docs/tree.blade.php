@props(['page' => null, 'folder' => null, 'archived' => false])
@php
    $library = \App\Models\DocFolder::library($archived);
    $groups = collect([['client' => null, ...$library]]);
    if (app(\App\Tenancy\Tenancy::class)->viewingAllOrganizations()) {
        $ids = $library['folders']->pluck('organization_id')->merge($library['pages']->pluck('organization_id'))->unique();
        $groups = \App\Models\Organization::whereKey($ids)->orderBy('name')->get(['id', 'name'])->map(fn ($client) => [
            'client' => $client->name,
            'pinned' => $library['pinned']->where('organization_id', $client->id)->values(),
            'folders' => $library['folders']->where('organization_id', $client->id)->values(),
            'pages' => $library['pages']->where('organization_id', $client->id)->values(),
        ]);
    }
    $around = $folder ?? $page?->folder;
    $tree = [
        'open' => $around ? array_map(fn ($f) => $f->public_id, $around->lineage()) : [],
        'page' => $page?->public_id,
        'folder' => $folder?->public_id,
    ];
@endphp
<nav data-doc-tree aria-label="Documentation folders" x-data="docTree" class="text-sm">
    @if ($library['folders']->isEmpty() && $library['pages']->isEmpty())
        <p class="px-2 text-gray-500 dark:text-gray-400">No pages yet.</p>
    @else
        @foreach ($groups as $group)
            @if ($group['client'] !== null)
                <h3 data-doc-client class="mb-1 px-2 text-xs font-semibold uppercase text-gray-400 dark:text-gray-500 @unless ($loop->first) mt-4 @endunless">{{ $group['client'] }}</h3>
            @endif
            @if ($group['pinned']->isNotEmpty())
                @include('components.docs.tree-pinned', ['pages' => $group['pinned'], 'tree' => $tree])
            @endif
            <ul class="space-y-0.5">
                @include('components.docs.tree-folders', ['folders' => $group['folders'], 'tree' => $tree])
                @include('components.docs.tree-pages', ['pages' => $group['pages'], 'tree' => $tree])
            </ul>
        @endforeach
    @endif
</nav>

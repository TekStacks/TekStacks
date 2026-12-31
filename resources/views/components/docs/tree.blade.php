@props(['space', 'page' => null, 'archived' => false, 'pages' => null, 'drag' => false])
@php
    $library = $pages ?? \App\Docs\PageTree::load($space, $archived);
    $tree = [
        'open' => array_map(fn ($branch) => $branch->public_id, $page ? [...$library->above($page), $page] : []),
        'page' => $page?->public_id,
        'home' => $space->home_page_id,
        'drag' => $drag && $space->readFrom() === null && auth()->user()->can('docs.manage'),
        'badges' => app(\App\Docs\PageAdditions::class),
    ];
@endphp
{{-- Keyed by where the open page is, so a page that moves gets a tree open to its new place. --}}
<nav data-doc-tree wire:key="tree-{{ implode('-', [$space->public_id, ...$tree['open']]) }}" aria-label="Pages in {{ $space->name }}" x-data="docTree" class="text-sm"
     @if ($tree['drag']) x-on:dragover="over($event)" x-on:dragleave="leave($event)" x-on:drop="drop($event)" @endif>
    <ul data-tree-top class="space-y-0.5">
        @include('components.docs.tree-pages', ['pages' => $library->pages, 'tree' => $tree])
    </ul>
</nav>

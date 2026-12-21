@props(['pages', 'depth' => 0])
<ul @class(['space-y-1', 'ml-5 mt-1 border-l border-gray-200 pl-3 dark:border-gray-700/60' => $depth > 0])>
    @foreach ($pages as $page)
        <li>
            <a href="{{ route('docs.show', $page) }}" @class(['hover:underline', 'font-medium text-gray-800 dark:text-gray-100' => $depth === 0, 'text-gray-500 line-through' => $page->archived_at])>{{ $page->title }}</a>
            @foreach (app(\App\Docs\PageAdditions::class)->listBadges($page) as $badge)
                <span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700 dark:bg-blue-500/20 dark:text-blue-300">{{ $badge->label }}</span>
            @endforeach
            @if ($page->children->isNotEmpty())
                @include('livewire.docs.tree', ['pages' => $page->children, 'depth' => $depth + 1])
            @endif
        </li>
    @endforeach
</ul>

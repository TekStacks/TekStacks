@props(['title', 'pages', 'icon' => 'heroicon-o-document-text'])
<section {{ $attributes->class('rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800') }}>
    <x-heading :level="2" :title="$title" class="wrap-anywhere" />
    <ul class="space-y-1">
        @foreach ($pages as $page)
            <li>
                <a href="{{ route('docs.show', $page) }}" class="flex items-start gap-1.5 py-1 font-medium text-gray-800 hover:underline dark:text-gray-100">
                    <x-filament::icon :icon="$icon" class="mt-1 h-4 w-4 shrink-0 text-gray-400" /><span class="min-w-0 wrap-anywhere">{{ $page->title }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>

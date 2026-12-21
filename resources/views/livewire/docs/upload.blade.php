<div class="space-y-6">
    <div>
        <a href="{{ route('docs.index') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-400">Documentation</a>
        <x-heading title="Upload a document for its images" class="mt-1 mb-0">
            Your AI assistant wrote these pages from a document and marked where each of its images goes. The images
            from the document you upload here fill those placeholders, in the order they appear in the document.
        </x-heading>
    </div>

    <section class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
        @if ($status === 'expired')
            <p class="text-sm text-gray-700 dark:text-gray-300">This link expired. Ask your AI assistant for a new one.</p>
        @elseif ($status === 'done')
            @php($result = $upload->result ?? [])
            <p class="text-sm text-gray-700 dark:text-gray-300">
                The images from <span class="font-medium">{{ $result['document'] ?? 'the document' }}</span> went into these pages.
            </p>
            <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($upload->pages as $page)
                    <li class="flex items-start justify-between gap-4 py-2">
                        <a href="{{ route('docs.show', $page) }}" class="min-w-0 break-words font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $page->title }}</a>
                        <span class="shrink-0 text-gray-600 dark:text-gray-400">
                            @if ($placed[$page->public_id] > 0)
                                {{ $placed[$page->public_id] }} {{ \Illuminate\Support\Str::plural('image', $placed[$page->public_id]) }} placed
                            @else
                                No images placed
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>

            @if (! empty($result['unresolved']))
                <x-heading :level="2" title="Not placed" class="mt-6">
                    These placeholders stay on their pages. Fix them, or ask your assistant for another link.
                </x-heading>
                <ul class="space-y-1 text-sm text-gray-700 dark:text-gray-300">
                    @foreach ($result['unresolved'] as $left)
                        <li class="break-words">
                            Image {{ $left['n'] }} on {{ $titles[$left['page']] ?? 'a page' }}@if ($left['text'] !== '') ({{ $left['text'] }})@endif:
                            {{ match ($left['reason']) { 'past_end' => 'past the end of the document', 'too_large' => 'larger than '.($result['max_mb'] ?? \App\Models\DocAttachment::MAX_KB / 1024).' MB', default => 'a format TekStacks cannot show' } }}
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (! empty($result['unreferenced']))
                @php($unplaced = count($result['unreferenced']))
                <p class="mt-6 text-sm text-gray-700 dark:text-gray-300">
                    {{ $unplaced === 1 ? '1 image in the document was not placed, because no placeholder named it.' : $unplaced.' images in the document were not placed, because no placeholder named them.' }}
                </p>
            @endif

            <p class="mt-6 text-sm text-gray-700 dark:text-gray-300">Ask your AI assistant to check the pages.</p>
        @else
            <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700/60">
                @foreach ($upload->pages as $page)
                    <li class="flex items-start justify-between gap-4 py-2">
                        <a href="{{ route('docs.show', $page) }}" class="min-w-0 break-words font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $page->title }}</a>
                        <span class="shrink-0 text-gray-600 dark:text-gray-400">
                            @if ($waiting[$page->public_id] > 0)
                                {{ $waiting[$page->public_id] }} {{ \Illuminate\Support\Str::plural('placeholder', $waiting[$page->public_id]) }} waiting
                            @else
                                No placeholders waiting
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">
                <x-files.chunked-upload :start-url="route('docs.upload-requests.uploads.start', $upload)" label="Upload the document"
                                        title="Upload the Word document" accept=".docx" :named="false" finishing="Filling your pages" />
            </div>
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">
                This link works until {{ $upload->expires_at->local()->format('M j, g:i A') }}, once, and only for you.
            </p>
        @endif
    </section>
</div>

@props(['parts'])
@foreach ($parts as $part)
    @php($markdown = $part['language'] === 'markdown')
    <section class="overflow-hidden rounded-xl bg-white shadow-xs dark:bg-gray-800" x-data="{ copied: false, source: {{ $markdown ? 'false' : 'true' }} }">
        <div class="flex items-center justify-between gap-4 border-b border-gray-100 px-4 py-2 text-sm dark:border-gray-700/60">
            <span class="font-medium">{{ $part['name'] }}</span>
            <span class="flex items-center gap-4">
                @if ($markdown)
                    <button type="button" class="text-blue-500 hover:text-blue-600" x-on:click="source = ! source" x-text="source ? 'Rendered' : 'Source'" x-bind:aria-pressed="source.toString()">Source</button>
                @endif
                <button type="button" class="text-blue-500 hover:text-blue-600"
                        x-on:click="navigator.clipboard.writeText($refs.code.textContent); copied = true; setTimeout(() => copied = false, 1500)"
                        x-text="copied ? 'Copied' : 'Copy'">Copy</button>
            </span>
        </div>
        @if ($markdown)
            <article x-show="! source" class="prose max-w-none p-6 dark:prose-invert">{{ \App\Docs\Markdown::render($part['content']) }}</article>
        @endif
        <pre @if ($markdown) x-cloak x-show="source" @endif class="max-h-[32rem] overflow-auto bg-gray-950 p-4 text-sm leading-relaxed text-gray-100"><code x-ref="code" data-highlight class="language-{{ $part['language'] }}">{{ $part['content'] }}</code></pre>
    </section>
@endforeach

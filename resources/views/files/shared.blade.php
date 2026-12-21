<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $file->name }}</title>
    <link rel="icon" type="image/svg+xml" href="/images/logo.svg">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-analytics-script />
    <script>
        document.documentElement.classList.toggle('dark', window.matchMedia('(prefers-color-scheme: dark)').matches);
    </script>
</head>
<body class="font-inter antialiased bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-400">
    <main class="mx-auto max-w-5xl space-y-6 px-4 py-10">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ $file->name }}</h1>
                @if ($file->description)<p class="mt-1">{{ $file->description }}</p>@endif
                <p class="mt-1 text-sm">Updated {{ $file->updated_at->toFormattedDateString() }}</p>
            </div>
            <a href="{{ route('files.shared.download', $token) }}" class="btn bg-blue-500 text-white hover:bg-blue-600">Download</a>
        </div>

        @foreach ($parts as $i => $part)
            <section class="overflow-hidden rounded-xl bg-white shadow-xs dark:bg-gray-800">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-2 text-sm dark:border-gray-700/60">
                    <span class="font-medium text-gray-800 dark:text-gray-100">{{ $part['name'] }}</span>
                    <span class="flex items-center gap-4">
                        <a href="{{ route('files.shared.raw', [$token, $i]) }}" class="text-blue-500 hover:text-blue-600">Raw</a>
                        <button type="button" class="text-blue-500 hover:text-blue-600" data-copy="code-{{ $i }}">Copy</button>
                    </span>
                </div>
                <pre class="overflow-auto bg-gray-950 p-4 text-sm leading-relaxed text-gray-100"><code id="code-{{ $i }}" data-highlight class="language-{{ $part['language'] }}">{{ $part['content'] }}</code></pre>
            </section>
        @endforeach

        <p class="text-center text-xs">Shared from <a href="https://{{ config('tenancy.base_domain') }}" class="hover:underline">TekStacks</a></p>
    </main>
    <script>
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-copy]');
            if (!button) return;
            navigator.clipboard.writeText(document.getElementById(button.dataset.copy).innerText);
            button.textContent = 'Copied';
            setTimeout(() => (button.textContent = 'Copy'), 1500);
        });
    </script>
</body>
</html>

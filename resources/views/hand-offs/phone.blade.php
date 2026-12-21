<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $task ?? 'TekStacks' }}</title>
    <link rel="icon" type="image/svg+xml" href="/images/logo.svg">
    {{-- None of the app's scripts: this page has no session, no CSRF refresh and no analytics. --}}
    @vite(['resources/css/app.css', 'resources/js/hand-off.js'])
    <script>
        const dark = window.matchMedia('(prefers-color-scheme: dark)');
        const apply = () => document.documentElement.classList.toggle('dark', dark.matches);
        apply();
        dark.addEventListener('change', apply);
    </script>
</head>
<body class="min-h-dvh font-inter antialiased bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-400">
{{-- A phone lending its camera to a computer. It shows the task and the record's name only; nothing else of
     TekStacks is reachable from here. --}}
    <main class="mx-auto flex min-h-dvh max-w-md flex-col gap-6 px-4 pb-[max(1.5rem,env(safe-area-inset-bottom))] pt-8">
        <div class="flex justify-center">
            <span class="inline-flex items-center gap-2 text-lg font-bold text-gray-800 dark:text-gray-100"><x-logo :wordmark="false" />TekStacks</span>
        </div>

        @if ($state === 'open')
            <div id="hand-off" class="flex flex-1 flex-col gap-6" data-kind="{{ $handOff->kind }}"
                 data-photos="{{ route('hand-off.photos', $token) }}" data-scans="{{ route('hand-off.scans', $token) }}" data-done="{{ route('hand-off.done', $token) }}"
                 data-field="{{ $handOff->field === 'search' ? 'the search box' : (\App\HandOffs\PhoneHandOffs::FIELDS[$handOff->field] ?? '') }}">
                <section class="rounded-2xl bg-white p-6 shadow-xs dark:bg-gray-800">
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-600 dark:text-blue-400">From your computer</p>
                    <h1 class="mt-1 text-2xl font-bold text-gray-800 dark:text-gray-100">{{ $task }}</h1>
                    <p class="mt-2 text-sm">
                        @if ($handOff->kind === 'photos')
                            Each photo goes straight to the rack on your computer. Location and camera details are removed when it is saved.
                        @elseif ($handOff->kind === 'image')
                            The photo becomes the location's image on your computer, such as the front of the building. Another photo replaces it. Location and camera details are removed when it is saved.
                        @else
                            What you scan appears on your computer. The camera stays on this phone; no video is sent.
                        @endif
                    </p>
                </section>

                <section class="flex flex-col gap-3">
                    @if (in_array($handOff->kind, ['photos', 'image'], true))
                        <label class="hidden h-14 cursor-pointer items-center justify-center gap-2 rounded-xl bg-blue-600 camera:flex text-base font-semibold text-white shadow-sm transition active:scale-[.98] active:bg-blue-700">
                            <x-filament::icon icon="heroicon-o-camera" class="h-6 w-6" />Take a photo
                            <input type="file" accept="image/*" capture="environment" class="sr-only" data-photo-input>
                        </label>
                        <label class="flex h-12 cursor-pointer items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white text-sm font-medium text-gray-700 transition active:scale-[.98] dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                            <x-filament::icon icon="heroicon-o-photo" class="h-5 w-5" />Choose a photo
                            <input type="file" accept="image/*" @if ($handOff->kind === 'photos') multiple @endif class="sr-only" data-photo-input>
                        </label>
                    @else
                        <p class="text-center text-sm camera:hidden">Open this link on your phone to scan.</p>
                        <button type="button" data-scan class="hidden h-14 camera:flex items-center justify-center gap-2 rounded-xl bg-blue-600 text-base font-semibold text-white shadow-sm transition active:scale-[.98] active:bg-blue-700">
                            <x-filament::icon icon="heroicon-o-qr-code" class="h-6 w-6" /><span data-scan-label>Scan</span>
                        </button>
                    @endif
                </section>

                <section class="rounded-2xl bg-white p-4 shadow-xs dark:bg-gray-800" aria-live="polite">
                    <p data-status class="text-sm font-medium text-gray-800 dark:text-gray-100">{{ match ($handOff->kind) { 'photos' => 'No photos sent yet.', 'image' => 'No image sent yet.', default => 'Nothing scanned yet.' } }}</p>
                    <p data-error class="mt-1 hidden text-sm text-red-600 dark:text-red-400"></p>
                    <div data-thumbs class="mt-3 grid grid-cols-4 gap-2 empty:hidden"></div>
                </section>

                <div class="mt-auto">
                    <button type="button" data-done class="flex h-12 w-full items-center justify-center rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 transition active:scale-[.98] dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Done</button>
                    <p class="mt-3 text-center text-xs text-gray-500">This link works for {{ \App\Models\PhoneHandOff::MINUTES }} minutes, on this phone only.</p>
                </div>
            </div>

            <section data-finished class="hidden rounded-2xl bg-white p-6 text-center shadow-xs dark:bg-gray-800">
                <x-filament::icon icon="heroicon-o-check-circle" class="mx-auto h-10 w-10 text-green-600 dark:text-green-400" />
                <h1 class="mt-2 text-2xl font-bold text-gray-800 dark:text-gray-100">All done</h1>
                <p class="mt-2 text-sm">You can close this tab and carry on at your computer.</p>
            </section>
        @else
            <section class="rounded-2xl bg-white p-6 text-center shadow-xs dark:bg-gray-800">
                <x-filament::icon :icon="$state === 'in-use' ? 'heroicon-o-device-phone-mobile' : 'heroicon-o-clock'" class="mx-auto h-10 w-10 text-gray-400" />
                @if ($state === 'in-use')
                    <h1 class="mt-2 text-2xl font-bold text-gray-800 dark:text-gray-100">This link is already in use.</h1>
                    <p class="mt-2 text-sm">Another phone opened it first. To use this phone instead, start again from your computer.</p>
                @else
                    <h1 class="mt-2 text-2xl font-bold text-gray-800 dark:text-gray-100">This link has ended.</h1>
                    <p class="mt-2 text-sm">Links from your computer work for {{ \App\Models\PhoneHandOff::MINUTES }} minutes, until you tap Done or close the window there. Click <strong>Use your phone</strong> on your computer again for a new one.</p>
                @endif
            </section>
        @endif
    </main>
</body>
</html>

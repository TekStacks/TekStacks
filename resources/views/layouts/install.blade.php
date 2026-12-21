@props(['title'])

{{--
    The installer's pages: no session meta, no Livewire, no analytics and no company, since they render before
    the database, the mail or any company exists. Only the app's built stylesheet, and the theme set before first paint.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex">

    <title>{{ $title }} · TekStacks</title>
    {{ $head ?? '' }}

    <link rel="icon" type="image/svg+xml" href="/images/logo.svg">
    @vite(['resources/css/app.css'])

    <script>
        (() => {
            const saved = localStorage.getItem('theme');
            const dark = saved === 'dark' || (saved !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        })();
    </script>
</head>
<body class="font-inter antialiased bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-400">
    <main class="relative flex min-h-[100dvh] flex-col items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-8 flex justify-center">
                <x-logo />
            </div>

            <div class="rounded-xl bg-white p-6 shadow-xs sm:p-8 dark:bg-gray-800">
                <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ $title }}</h1>

                <div class="mt-6">
                    @if (session('install.status'))
                        <div role="status" class="mb-4 rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">{{ session('install.status') }}</div>
                    @endif
                    {{ $slot }}
                </div>
            </div>
        </div>
    </main>
</body>
</html>

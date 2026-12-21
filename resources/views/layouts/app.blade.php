@props(['title' => null, 'suffix' => 'TekStacks'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="session-lifetime" content="{{ config('session.lifetime') }}">

    <title>{{ isset($title) && $title !== $suffix ? $title.' · '.$suffix : $suffix }}</title>

    @if (app(\App\Tenancy\Tenancy::class)->initialized() && ($tabIcon = \App\Branding\CompanyLogo::url(app(\App\Tenancy\Tenancy::class)->tenant(), 'square_light')))
        <link rel="icon" type="image/png" href="{{ $tabIcon }}">
    @else
        <link rel="icon" type="image/svg+xml" href="/images/logo.svg">
        <link rel="icon" type="image/png" sizes="96x96" href="/images/favicon-96.png">
        <link rel="icon" href="/favicon.ico" sizes="48x48">
    @endif
    <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">

    {{ $head ?? '' }}

    @filamentStyles
    {{-- Packages' own scripts after the core's, so what they register on alpine:init is there first. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js', ...app(\App\Frontend\PageScripts::class)->all()])
    <x-analytics-script />
    @livewireStyles

    {{-- Before first paint, so the page never flashes the wrong theme. --}}
    <script>
        (() => {
            const saved = localStorage.getItem('theme');
            const dark = saved === 'dark' || (saved !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            document.documentElement.dataset.themeMode = ['light', 'dark'].includes(saved) ? saved : 'system';
        })();
    </script>
</head>
<body {{ $attributes->merge(['class' => 'font-inter antialiased bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-400']) }}>
    @if (session('page_expired'))
        <div role="alert" class="fixed inset-x-0 top-3 z-50 mx-auto w-fit max-w-[calc(100%-2rem)] rounded-lg bg-amber-100 px-4 py-2 text-sm text-amber-900 shadow dark:bg-amber-900/80 dark:text-amber-100" x-data x-init="setTimeout(() => $el.remove(), 8000)">{{ session('page_expired') }}</div>
    @endif
    <div id="page-expired-notice" hidden class="fixed inset-x-0 top-3 z-50 mx-auto w-fit max-w-[calc(100%-2rem)] rounded-lg bg-white px-4 py-3 text-sm shadow-lg ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
        <p class="font-semibold text-gray-800 dark:text-gray-100">Page expired</p>
        <p class="mt-1 text-gray-600 dark:text-gray-400">This page expired while it was open. Reload the page to continue.</p>
        <div class="mt-3 flex gap-2">
            <button type="button" data-reload class="rounded-md bg-blue-500 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-600">Reload page</button>
            <button type="button" data-dismiss class="rounded-md px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700">Dismiss</button>
        </div>
    </div>
    {{ $slot }}

    {{-- Livewire needs the session, which a cached public page has none of. --}}
    @if (request()->hasSession())
        @livewire('notifications')
    @endif

    @livewireScripts
    @filamentScripts
</body>
</html>

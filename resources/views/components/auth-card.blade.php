@props(['title', 'subtitle' => null])

<main class="relative flex min-h-[100dvh] flex-col items-center justify-center px-4 py-12">
    <div class="absolute right-4 top-4 sm:right-6 sm:top-6">
        <x-theme-toggle />
    </div>

    <div class="w-full max-w-md">
        <div class="mb-8 flex justify-center">
            @if (app(\App\Tenancy\Tenancy::class)->initialized() && ($logo = \App\Branding\CompanyLogo::url(app(\App\Tenancy\Tenancy::class)->tenant())))
                <img src="{{ $logo }}" alt="{{ app(\App\Tenancy\Tenancy::class)->tenant()->name }}" class="h-12 w-auto max-w-64 object-contain dark:hidden">
                <img src="{{ \App\Branding\CompanyLogo::url(app(\App\Tenancy\Tenancy::class)->tenant(), 'wide_dark') }}" alt="{{ app(\App\Tenancy\Tenancy::class)->tenant()->name }}" class="hidden h-12 w-auto max-w-64 object-contain dark:block">
            @else
                <x-logo />
            @endif
        </div>

        <div class="rounded-xl bg-white p-6 shadow-xs sm:p-8 dark:bg-gray-800">
            <h1 class="break-words text-2xl font-bold text-gray-800 dark:text-gray-100">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-1 break-words text-sm text-gray-600 dark:text-gray-400">{{ $subtitle }}</p>
            @endif
            @if (session('status'))
                <div class="mt-4 rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">{{ session('status') }}</div>
            @endif

            <div class="mt-6">
                {{ $slot }}
            </div>
        </div>
    </div>
</main>

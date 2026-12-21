@props(['title' => null])

<x-layouts::app :title="$title ?? app(\App\Tenancy\Tenancy::class)->tenant()->shortName()" :suffix="app(\App\Tenancy\Tenancy::class)->tenant()->shortName()"
    :class="'font-inter antialiased bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-400'"
    x-data="{ sidebarOpen: false, sidebarExpanded: (localStorage.getItem('sidebar-expanded') ?? String(window.innerWidth >= 1536)) === 'true' }"
    x-init="$watch('sidebarExpanded', value => localStorage.setItem('sidebar-expanded', value))"
    ::class="{ 'sidebar-expanded': sidebarExpanded }">

    @if (auth()->check() && ($broadcast = \App\Support\BroadcastConfig::browser()))
        {{-- Echo's broadcaster settings, read at run time rather than baked into the committed build. --}}
        <x-slot:head><meta name="broadcast-config" content="{{ json_encode($broadcast) }}"></x-slot:head>
    @endif

    <script>
        // Before first paint, so the sidebar never opens or closes in view.
        document.body.classList.toggle('sidebar-expanded', (localStorage.getItem('sidebar-expanded') ?? String(window.innerWidth >= 1536)) === 'true');
    </script>

    <div class="flex h-[100dvh] overflow-hidden">
        <livewire:shell.sidebar />

        <div class="relative flex flex-col flex-1 overflow-y-auto overflow-x-hidden">
            <livewire:shell.header />

            @if (\App\Demo\Demo::active())
                @include('demo.banner')
            @endif

            @if (app(\App\Install\ReleaseCheck::class)->offered() && auth()->user()->can('settings.manage'))
                <livewire:shell.release-notice />
            @endif

            @unless (auth()->user()->hasVerifiedEmail())
                <div class="bg-yellow-50 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300">
                    <p class="px-4 sm:px-6 lg:px-8 py-2 text-sm">
                        Check {{ auth()->user()->email }} for a link to verify your email.
                        <a class="underline" href="{{ route('verification.notice') }}">Send it again</a>
                    </p>
                </div>
            @endunless

            @php
                $billingTenant = app(\App\Tenancy\Tenancy::class)->tenant();
                $accountBanner = app(\App\Accounts\AccountStatus::class)->banner($billingTenant, auth()->user());
            @endphp
            @if ($accountBanner && ! $accountBanner->sidebar)
                <div class="bg-red-50 text-red-800 dark:bg-red-900/30 dark:text-red-300">
                    <p class="px-4 sm:px-6 lg:px-8 py-2 text-sm">{{ $accountBanner->message }} <a class="font-medium underline" href="{{ $accountBanner->url }}">{{ $accountBanner->link }}</a> {{ $accountBanner->after }}</p>
                </div>
            @endif

            @if ($billingTenant->clients_delete_on && Route::has('billing.clients') && auth()->user()->can('billing.manage') && ! request()->routeIs('billing.clients'))
                <div class="bg-red-50 text-red-800 dark:bg-red-900/30 dark:text-red-300">
                    <p class="px-4 sm:px-6 lg:px-8 py-2 text-sm">Your plan does not include clients. They are deleted on {{ $billingTenant->clients_delete_on->toFormattedDateString() }} unless merged into your company or you move to a plan with clients. <a class="font-medium underline" href="{{ route('billing.clients') }}">Handle clients</a></p>
                </div>
            @endif

            <main class="grow">
                <div class="px-4 sm:px-6 lg:px-8 py-8 w-full max-w-9xl mx-auto">
                    @if ($billingTenant->managesClients() && ! request()->routeIs('clients.*', 'users.*', 'roles.*', 'settings', 'settings.*', 'domains.*', 'storage.settings', 'billing', 'billing.*'))
                        <p class="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-blue-600 dark:text-blue-400">
                            <x-filament::icon icon="heroicon-m-building-office-2" class="h-4 w-4" />
                            {{ app(\App\Tenancy\Tenancy::class)->viewingAllOrganizations() ? 'All clients' : app(\App\Tenancy\Tenancy::class)->organization()->name }}
                        </p>
                    @endif
                    {{ $slot }}
                </div>
            </main>
            <x-app.footer />
            @foreach (app(\App\Slots\SlotRegistry::class)->sections([\App\Slots\Slot::Layout], auth()->user(), $billingTenant) as $section)
                @livewire($section->component, key('layout-'.$section->component))
            @endforeach
        </div>
    </div>
</x-layouts::app>

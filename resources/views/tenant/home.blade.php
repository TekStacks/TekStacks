@php
    $lifecycle = app(\App\Assets\Lifecycle::class);
    $pastEndOfLife = $lifecycle->approaching(\App\Models\Asset::query())
        ->whereRaw($lifecycle->endOfLifeSql().' < ?', [now()->toDateString()])->count();
    $cards = [
        ['label' => 'Equipment', 'value' => \App\Models\Asset::active()->count(), 'href' => route('assets.index')],
        ['label' => 'Assigned', 'value' => \App\Models\Asset::where('status', \App\Assets\AssetStatus::Assigned->value)->count(),
            'href' => route('assets.index', ['filters' => ['status_id' => ['value' => \App\Models\Status::where('role', 'assigned')->value('public_id')]]])],
        ['label' => 'Unreturned', 'value' => $unreturned = \App\Assets\Unreturned::query()->count(),
            'href' => route('assets.unreturned'), 'tone' => $unreturned > 0 ? 'text-red-500' : null],
        ['label' => 'Past end of life', 'value' => $pastEndOfLife, 'href' => null, 'tone' => $pastEndOfLife > 0 ? 'text-red-500' : null],
        ...(app(\App\Tenancy\Tenancy::class)->tenant()->hasFeature(\App\Features\Feature::Services) && auth()->user()->can('services.view')
            ? [['label' => 'Services expiring in 30 days', 'value' => $expiring = \App\Models\Service::expiringBy(now()->addDays(30))->count(),
                'href' => route('services.index', ['filters' => ['expiring' => ['isActive' => true]]]), 'tone' => $expiring > 0 ? 'text-yellow-500' : null]]
            : []),
        ['label' => 'Warranties ending in 90 days', 'value' => \App\Models\WarrantyContract::whereBetween('ends_at', [now()->toDateString(), now()->addDays(90)->toDateString()])->count(), 'href' => route('warranty-contracts.index')],
    ];
@endphp

<x-layouts::tenant>
    <div class="mb-8">
        <h1 class="text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ app(\App\Tenancy\Tenancy::class)->organization()->name }}</h1>
    </div>

    {{-- Hidden for a person linked to a provider who signed in through it, and while a provider is the company's only way in. --}}
    @unless (auth()->user()->hasEnabledTotp() || auth()->user()->passkeys()->exists()
        || (auth()->user()->external_id !== null && \App\Auth\SignIn\SignInMethod::tryFrom((string) session(\App\Auth\SignIn\SignInGate::METHOD_SESSION_KEY))?->signInProvider() !== null)
        || app(\App\Auth\SignIn\SignInProviders::class)->onlyWayIn(app(\App\Tenancy\Tenancy::class)->tenant()))
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-blue-200 bg-blue-50 p-4 dark:border-blue-500/30 dark:bg-blue-500/10">
            <div>
                @if (\App\Mail\MailSwitch::on())
                    <p class="font-semibold text-gray-800 dark:text-gray-100">Skip the emailed code next time</p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">Add a passkey to sign in with your fingerprint, face or screen lock and no password, or add an authenticator app to use a code from your phone instead of your inbox. Either keeps your account safer.</p>
                @else
                    <p class="font-semibold text-gray-800 dark:text-gray-100">Protect your sign in</p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">This install sends no email, so your password alone signs you in. Add a passkey to sign in with your fingerprint, face or screen lock, or an authenticator app for a code from your phone, so a stolen password is not enough.</p>
                @endif
            </div>
            <x-filament::button tag="a" href="{{ route('security') }}">Set it up</x-filament::button>
        </div>
    @endunless

    @can('viewAny', \App\Models\Asset::class)
        <div class="grid grid-cols-12 gap-6">
            <div @class(["col-span-full grid grid-cols-1 sm:grid-cols-2 gap-6", count($cards) > 5 ? "xl:grid-cols-6" : "xl:grid-cols-5"])>
            @foreach ($cards as $card)
                <div class="bg-white dark:bg-gray-800 shadow-xs rounded-xl">
                    <div class="px-5 py-5">
                        <div class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase mb-1">{{ $card['label'] }}</div>
                        <div @class(['text-3xl font-bold', $card['tone'] ?? 'text-gray-800 dark:text-gray-100'])>{{ number_format($card['value']) }}</div>
                        @if ($card['href'])
                            <a class="mt-2 inline-block text-sm font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ $card['href'] }}">View</a>
                        @endif
                    </div>
                </div>
            @endforeach
            </div>

            <div class="col-span-full grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3">
                @foreach (\App\Dashboard\Stacks::forDashboard(auth()->user()) as $stack)
                    <section class="rounded-xl bg-white shadow-xs dark:bg-gray-800">
                        <header class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3 dark:border-gray-700/60">
                            <h2 class="flex items-center gap-2 font-semibold text-gray-800 dark:text-gray-100">
                                <x-filament::icon :icon="$stack['icon']" class="h-5 w-5 text-blue-500" />
                                {{ $stack['name'] }}
                            </h2>
                            <a class="text-sm font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ $stack['href'] }}">Open</a>
                        </header>
                        <ul class="divide-y divide-gray-100 px-5 dark:divide-gray-700/60">
                            @foreach ($stack['numbers'] as $number)
                                <li>
                                    <a href="{{ $number['href'] }}" class="flex items-center justify-between gap-3 py-2 text-sm hover:text-blue-500">
                                        <span>{{ $number['label'] }}</span>
                                        <span @class(['font-semibold', $number['tone'] ?? 'text-gray-800 dark:text-gray-100'])>{{ $number['value'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            @can('tasks.manage')
                <div class="col-span-full home-card">
                    <livewire:dashboard.tasks />
                </div>
            @endcan

            <div class="col-span-full home-card">
                <livewire:dashboard.end-of-life />
            </div>
        </div>
    @else
        @can('tasks.manage')
            <div class="home-card"><livewire:dashboard.tasks /></div>
        @endcan
    @endcan
</x-layouts::tenant>

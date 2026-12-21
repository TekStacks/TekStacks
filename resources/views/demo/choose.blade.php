<x-layouts::app title="Try the TekStacks demo">
    <x-auth-card title="Thank you for trying the TekStacks demo">
        <div class="mb-6 space-y-3 text-sm text-gray-600 dark:text-gray-400">
            <p>This page is only for the demo; your own TekStacks company opens straight to its sign in.</p>
            <p>We have prepared two fictional companies for you to explore, each with years of history: an MSP that manages IT for its clients, and a credit union with a traditional corporate IT team.</p>
            <p>Sign in to either with the login shown. Change anything you like: everyone shares these companies.</p>
            @php($reset = \App\Demo\Demo::nextReset())
            <p class="rounded-lg bg-blue-500/10 px-3 py-2 font-medium text-blue-700 dark:text-blue-300">
                The demo resets every 3 hours, putting both companies back the way they were. Next reset:
                {{ $reset->format('H:i') }} UTC, {{ $reset->diffForHumans(['parts' => 2, 'join' => ' and ']) }}.
            </p>
        </div>
        <div class="space-y-4">
            @foreach ($companies as $company)
                <div class="rounded-lg border border-gray-200 px-4 py-3 dark:border-gray-700/60">
                    @if ($company['logo'])
                        <img src="{{ $company['logo'] }}" alt="" class="mb-2 h-10 w-auto max-w-56 object-contain dark:hidden">
                        <img src="{{ $company['logo_dark'] }}" alt="" class="mb-2 hidden h-10 w-auto max-w-56 object-contain dark:block">
                    @endif
                    <p class="font-semibold text-gray-800 dark:text-gray-100">{{ $company['name'] }}</p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">{{ $company['about'] }}</p>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        <dt class="text-gray-500 dark:text-gray-400">Email</dt>
                        <dd class="font-mono text-gray-800 select-all dark:text-gray-100">{{ $company['email'] }}</dd>
                        <dt class="text-gray-500 dark:text-gray-400">Password</dt>
                        <dd class="font-mono text-gray-800 select-all dark:text-gray-100">{{ \App\Demo\Demo::PASSWORD }}</dd>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <a href="{{ $company['url'] }}" class="btn-sm bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">Open {{ $company['name'] }}</a>
                        <a href="{{ $company['login'] }}" class="btn-sm border-gray-200 text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:text-gray-300">Sign in yourself</a>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-6 text-sm text-gray-600 dark:text-gray-400">
            Ready for your own? <a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ config('demo.signup_url') }}">Start free trial</a>
            or <a class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400" href="{{ config('demo.site_url') }}">Start at tekstacks.com</a>
        </p>
    </x-auth-card>
</x-layouts::app>

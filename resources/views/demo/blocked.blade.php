<x-layouts::app title="Not in the demo">
    <x-auth-card title="Not in the demo" subtitle="This reaches real people or real services (email, billing, sign in providers, domains, storage or sign in settings), so the demo leaves it out. Your own company has all of it.">
        <div class="flex flex-wrap gap-3">
            <a href="{{ url('/') }}" class="btn bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white">Back to the demo</a>
            <a href="{{ config('demo.site_url') }}" class="btn border-gray-200 text-gray-800 hover:border-gray-300 dark:border-gray-700/60 dark:text-gray-300">Start your own</a>
        </div>
    </x-auth-card>
</x-layouts::app>

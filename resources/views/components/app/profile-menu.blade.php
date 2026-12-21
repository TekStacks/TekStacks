@php
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->join('');
@endphp

<div class="relative inline-flex" x-data="{ open: false }">
    <button class="inline-flex justify-center items-center group" aria-haspopup="true" @click.prevent="open = ! open" :aria-expanded="open">
        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-blue-500 text-xs font-semibold uppercase text-white" aria-hidden="true">{{ $initials }}</span>
        <span class="hidden sm:flex items-center truncate">
            <span class="truncate ml-2 text-sm font-medium text-gray-600 dark:text-gray-100 group-hover:text-gray-800 dark:group-hover:text-white">{{ $user->name }}</span>
            <svg class="w-3 h-3 shrink-0 ml-1 fill-current text-gray-400 dark:text-gray-500" viewBox="0 0 12 12" aria-hidden="true"><path d="M5.9 11.4L.5 6l1.4-1.4 4 4 4-4L11.3 6z" /></svg>
        </span>
    </button>
    <div class="origin-top-right z-10 absolute top-full right-0 min-w-48 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700/60 py-1.5 rounded-lg shadow-lg overflow-hidden mt-1"
         @click.outside="open = false" @keydown.escape.window="open = false" x-show="open" x-cloak
         x-transition:enter="transition ease-out duration-200 transform" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-out duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
        <div class="pt-0.5 pb-2 px-3 mb-1 border-b border-gray-200 dark:border-gray-700/60">
            <div class="font-medium text-gray-800 dark:text-gray-100">{{ $user->name }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $user->getRoleNames()->first() ?? 'No role' }}</div>
        </div>
        <ul>
            <li><a class="font-medium text-sm text-blue-500 hover:text-blue-600 dark:hover:text-blue-400 flex items-center py-1 px-3" href="{{ route('security') }}">Profile and security</a></li>
            <li><a class="font-medium text-sm text-blue-500 hover:text-blue-600 dark:hover:text-blue-400 flex items-center py-1 px-3" href="{{ app(\App\Support\SiteLinks::class)->help() }}" target="_blank" rel="noopener">Help guides</a></li>
            @foreach (app(\App\Slots\SlotRegistry::class)->sections([\App\Slots\Slot::ProfileMenu], $user, app(\App\Tenancy\Tenancy::class)->tenant()) as $section)
                @livewire($section->component, key('profile-menu-'.$section->component))
            @endforeach
            <li>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="font-medium text-sm text-blue-500 hover:text-blue-600 dark:hover:text-blue-400 flex w-full items-center py-1 px-3">Sign out</button>
                </form>
            </li>
        </ul>
    </div>
</div>

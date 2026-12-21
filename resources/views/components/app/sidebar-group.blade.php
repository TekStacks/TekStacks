@props(['label', 'icon', 'active' => false])

{{-- Open while one of its pages is current; otherwise as the person left it, remembered in localStorage
     (sidebar-groups) and applied before first paint by the sidebar's script. --}}
<li @class([
    'pl-4 pr-3 py-2 rounded-lg mb-0.5 last:mb-0 bg-linear-to-r',
    'from-blue-500/[0.12] dark:from-blue-500/[0.24] to-blue-500/[0.04]' => $active,
    'lg:sidebar-collapsed:hover:from-blue-500/[0.06] lg:sidebar-collapsed:hover:to-blue-500/[0.02] dark:lg:sidebar-collapsed:hover:from-blue-500/[0.12] lg:sidebar-collapsed:has-focus-visible:from-blue-500/[0.06] lg:sidebar-collapsed:has-focus-visible:to-blue-500/[0.02] dark:lg:sidebar-collapsed:has-focus-visible:from-blue-500/[0.12]' => ! $active,
]) data-sidebar-group="{{ $label }}" data-sidebar-tip="{{ $label }}"
    x-data="{
        active: {{ $active ? 'true' : 'false' }}, label: @js($label),
        open: {{ $active ? 'true' : 'false' }} || (() => { try { return JSON.parse(localStorage.getItem('sidebar-groups') || '{}')[@js($label)] === true } catch (e) { return false } })(),
        remember() { try { const all = JSON.parse(localStorage.getItem('sidebar-groups') || '{}'); all[this.label] = this.open; localStorage.setItem('sidebar-groups', JSON.stringify(all)) } catch (e) {} },
    }" x-on:sidebar-groups.window="open = $event.detail.open || active; remember()">
    <a href="#0" @click.prevent="open = ! open; remember(); sidebarExpanded = true" :aria-expanded="open" @class([
        'block text-gray-800 dark:text-gray-100 truncate transition',
        'hover:text-gray-900 dark:hover:text-white' => ! $active,
    ])>
        <div class="flex items-center justify-between">
            <div class="flex min-w-0 items-center">
                <x-filament::icon :icon="$icon" @class(['h-5 w-5 shrink-0', 'text-blue-500' => $active, 'text-gray-400 dark:text-gray-500' => ! $active]) />
                <span class="truncate text-sm font-medium ml-4 lg:opacity-0 lg:sidebar-expanded:opacity-100 duration-200">{{ $label }}</span>
            </div>
            <div class="flex shrink-0 ml-2 lg:opacity-0 lg:sidebar-expanded:opacity-100 duration-200">
                <svg class="w-3 h-3 shrink-0 ml-1 fill-current text-gray-400 dark:text-gray-500" :class="open ? 'rotate-180' : 'rotate-0'" viewBox="0 0 12 12" aria-hidden="true">
                    <path d="M5.9 11.4L.5 6l1.4-1.4 4 4 4-4L11.3 6z" />
                </svg>
            </div>
        </div>
    </a>
    <div class="lg:hidden lg:sidebar-expanded:block">
        <ul @class(['pl-9 mt-1', 'hidden' => ! $active]) :class="open ? 'block!' : 'hidden'" data-sidebar-group-list>
            {{ $slot }}
        </ul>
    </div>
</li>

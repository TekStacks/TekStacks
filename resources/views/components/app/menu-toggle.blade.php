{{-- On a desktop it collapses the sidebar to icons or expands it, remembered per person (sidebar-expanded in
     localStorage); on a phone it opens the drawer. --}}
<button type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700/50 dark:hover:text-gray-400"
        x-data="{ desktop: window.matchMedia('(min-width: 1024px)').matches }" x-on:resize.window="desktop = window.matchMedia('(min-width: 1024px)').matches"
        x-on:click.stop="desktop ? (sidebarExpanded = ! sidebarExpanded) : (sidebarOpen = ! sidebarOpen)"
        aria-controls="sidebar" x-bind:aria-expanded="(desktop ? sidebarExpanded : sidebarOpen).toString()"
        x-bind:aria-label="desktop ? (sidebarExpanded ? 'Collapse menu' : 'Expand menu') : 'Open menu'" aria-label="Menu" data-menu-toggle>
    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
        <rect x="2.75" y="3.75" width="14.5" height="12.5" rx="2" />
        <path d="M7.75 3.75v12.5" />
    </svg>
</button>

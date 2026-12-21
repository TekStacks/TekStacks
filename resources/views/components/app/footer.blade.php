@if (app(\App\Branding\VersionNotice::class)->shown())
    @php($coreVersion = app(\App\Modules\CoreVersion::class))
    <footer class="px-4 sm:px-6 lg:px-8 pb-6 text-xs text-gray-500 dark:text-gray-400">
        <p class="max-w-9xl mx-auto flex flex-wrap items-center justify-center gap-x-2 gap-y-1 text-center">
            <span class="inline-flex items-center gap-1.5">
                <span>TekStacks</span>
                <a href="{{ $coreVersion->releaseUrl() }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-blue-50 px-2 py-0.5 font-semibold text-blue-700 hover:bg-blue-100 dark:bg-blue-500/15 dark:text-blue-300 dark:hover:bg-blue-500/25">v{{ $coreVersion->version }}</a>
            </span>
            <span aria-hidden="true">&middot;</span>
            <a class="underline hover:text-gray-700 dark:hover:text-gray-200" href="https://tekstacks.org">tekstacks.org</a>
        </p>
    </footer>
@endif

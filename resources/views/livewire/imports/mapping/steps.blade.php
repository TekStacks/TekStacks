{{-- The import's progress, then the file being mapped. --}}
<div class="space-y-3">
    <nav aria-label="Import progress">
        <ol class="flex flex-wrap items-center gap-x-3 gap-y-2 text-xs font-medium text-gray-500 sm:gap-x-4 sm:text-sm dark:text-gray-400">
            <li class="flex items-center gap-2">
                <span class="flex size-6 items-center justify-center rounded-full bg-green-500 text-white">
                    <x-filament::icon icon="heroicon-m-check" class="size-4" />
                </span>
                Upload
            </li>
            <li aria-hidden="true" class="hidden h-0.5 w-10 bg-gray-200 sm:block dark:bg-gray-700/60"></li>
            <li aria-current="step" class="flex items-center gap-2 font-semibold text-blue-600 dark:text-blue-400">
                <span class="flex size-6 items-center justify-center rounded-full bg-blue-500 text-white">2</span>
                Map columns
            </li>
            <li aria-hidden="true" class="hidden h-0.5 w-10 bg-gray-200 sm:block dark:bg-gray-700/60"></li>
            <li class="flex items-center gap-2">
                <span class="flex size-6 items-center justify-center rounded-full bg-white ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-gray-700">3</span>
                Review and apply
            </li>
        </ol>
    </nav>
    <p class="flex flex-wrap items-center gap-x-2 text-sm text-gray-500 dark:text-gray-400">
        <x-filament::icon icon="heroicon-o-document-text" class="size-5 text-green-600 dark:text-green-500" />
        <span class="font-medium break-all text-gray-800 dark:text-gray-100">{{ $file }}</span>
        <span aria-hidden="true">·</span>
        <span>{{ \Illuminate\Support\Number::format($rows) }} {{ str('row')->plural($rows) }}</span>
        <span aria-hidden="true">·</span>
        <span>{{ \Illuminate\Support\Number::format($columns) }} {{ str('column')->plural($columns) }}</span>
    </p>
</div>

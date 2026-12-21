<x-layouts::install title="Check the import">
    @isset($error)
        <div role="alert" class="mb-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ $error }}</div>
    @endisset
    <div class="rounded-lg bg-green-500/10 px-3 py-2 text-sm text-green-700 dark:text-green-400">{{ $company ?? 'Your company' }} is imported. Read what came in and what did not, then finish installing.</div>

    @if ($report !== null)
        @include('install.partials.import-report', ['report' => $report])
    @else
        <p class="mt-4 text-sm">The report was shown in the browser that ran the import.</p>
    @endif

    <p class="mt-6 text-sm">Passwords are not in an export: you sign in with the one you just chose, and everyone else sets a new one.</p>

    <form method="POST" action="/install/import/finish" class="mt-6 space-y-4">
        @csrf
        <div>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="release_check" value="1" class="form-checkbox">
                <span>Check for new releases</span>
            </label>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Once a day TekStacks sends its version number, and nothing else, to tekstacks.org to learn whether a newer release is out.</p>
        </div>
        <x-button>Finish installing</x-button>
    </form>
</x-layouts::install>

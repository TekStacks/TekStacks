<x-layouts::tenant title="Search">
    <h1 class="text-2xl md:text-3xl text-gray-800 dark:text-gray-100 font-bold">{{ $code === '' ? 'Search' : 'Results for '.$code }}</h1>

    <form method="GET" action="{{ route('assets.lookup') }}" class="mt-4 flex max-w-xl gap-2" role="search">
        <label for="lookup-code" class="sr-only">Search, or scan a tag</label>
        <input id="lookup-code" name="code" type="search" value="{{ $code }}" autofocus autocomplete="off"
               placeholder="Scan a tag, or search equipment, people and places"
               class="form-input w-full">
        <x-button class="w-auto">Search</x-button>
    </form>

    @if ($matches->isNotEmpty())
        <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">More than one piece of equipment has that tag, serial number or MAC address. Pick one.</p>
        <ul class="mt-2 divide-y divide-gray-200 rounded-xl bg-white shadow-xs dark:divide-gray-700/60 dark:bg-gray-800">
            @foreach ($matches as $asset)
                <li>
                    <a href="{{ route('assets.show', $asset) }}" class="flex justify-between gap-4 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-800">
                        <span>{{ trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? '')) ?: $asset->type?->name }} · {{ $asset->asset_tag ?? 'untagged' }}</span>
                        <span class="text-sm text-gray-500">{{ $asset->organization?->name }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @foreach ($groups as $group)
        <section class="mt-6">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $group['title'] }}</h2>
            <ul class="mt-2 divide-y divide-gray-200 rounded-xl bg-white shadow-xs dark:divide-gray-700/60 dark:bg-gray-800">
                @foreach ($group['results'] as $result)
                    <li>
                        <a href="{{ $result['url'] }}" class="flex flex-wrap justify-between gap-x-4 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-800">
                            <span class="font-medium">{{ $result['label'] }}</span>
                            @if ($result['detail'])<span class="text-sm text-gray-500">{{ $result['detail'] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($code !== '' && $matches->isEmpty() && $groups === [])
        <p class="mt-4 text-gray-700 dark:text-gray-300">Nothing matches {{ $code }}.</p>
    @endif
    @if ($code !== '' && $matches->isEmpty())
        @can('create', \App\Models\Asset::class)
            @if ($mac)
                <a href="{{ route('assets.create', ['mac' => $mac]) }}" class="mt-4 inline-block font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400">Add equipment with MAC address {{ $mac }}</a>
            @else
                <a href="{{ route('assets.create', ['tag' => $code]) }}" class="mt-4 inline-block font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400">Add equipment tagged {{ $code }}</a>
            @endif
        @endcan
    @endif
</x-layouts::tenant>

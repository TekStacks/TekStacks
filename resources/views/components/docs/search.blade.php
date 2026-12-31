@props(['q' => '', 'archived' => false, 'id' => 'docs-search', 'space' => null, 'spaces' => null])
{{-- In a space the box searches that space; with results, a list of spaces changes where it looks. --}}
<form data-doc-search method="GET" action="{{ route('docs.index') }}" role="search" {{ $attributes->class('space-y-2') }}>
    <label for="{{ $id }}" class="sr-only">{{ $space && ! $spaces ? 'Search this space' : 'Search documentation' }}</label>
    <input id="{{ $id }}" type="search" name="q" value="{{ $q }}" placeholder="{{ $space && ! $spaces ? 'Search this space' : 'Search pages' }}" maxlength="200"
           class="form-input w-full text-sm">
    @if ($space && ! ($spaces?->count() > 1))
        <input type="hidden" name="space" value="{{ $space->public_id }}">
    @endif
    @if (trim($q) !== '')
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            @if ($spaces?->count() > 1)
                <label for="{{ $id }}-space" class="sr-only">Search in</label>
                <select id="{{ $id }}-space" name="space" class="form-select w-auto max-w-full py-1 text-sm" x-data x-on:change="$el.form.requestSubmit()">
                    <option value="">Every space</option>
                    @foreach ($spaces as $choice)
                        <option value="{{ $choice->public_id }}" @selected($choice->is($space))>{{ $choice->label() }}</option>
                    @endforeach
                </select>
            @endif
            <label class="flex items-center gap-2 px-1 text-xs text-gray-600 dark:text-gray-400">
                <input type="checkbox" name="archived" value="1" @checked($archived) class="form-checkbox"
                       x-data x-on:change="$el.form.requestSubmit()"> Include archived
            </label>
        </div>
    @elseif ($archived)
        <input type="hidden" name="archived" value="1">
    @endif
</form>

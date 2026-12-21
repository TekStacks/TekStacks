@props(['q' => '', 'archived' => false, 'id' => 'docs-search', 'scope' => null, 'scoped' => false])
<form data-doc-search method="GET" action="{{ route('docs.index') }}" role="search" {{ $attributes->class('space-y-2') }}>
    <label for="{{ $id }}" class="sr-only">Search documentation</label>
    <input id="{{ $id }}" type="search" name="q" value="{{ $q }}" placeholder="Search pages" maxlength="200"
           class="form-input w-full text-sm">
    @if ($scope !== null)
        <label class="flex items-center gap-2 px-1 text-xs text-gray-600 dark:text-gray-400">
            <input type="checkbox" name="folder" value="{{ $scope->public_id }}" @checked($scoped) class="form-checkbox"
                   @if (trim($q) !== '') x-data x-on:change="$el.form.requestSubmit()" @endif> This folder
        </label>
    @endif
    @if (trim($q) !== '')
        <label class="flex items-center gap-2 px-1 text-xs text-gray-600 dark:text-gray-400">
            <input type="checkbox" name="archived" value="1" @checked($archived) class="form-checkbox"
                   x-data x-on:change="$el.form.requestSubmit()"> Include archived
        </label>
    @elseif ($archived)
        <input type="hidden" name="archived" value="1">
    @endif
</form>

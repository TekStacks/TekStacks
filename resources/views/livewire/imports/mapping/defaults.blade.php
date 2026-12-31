{{-- The fields no column goes to in one card: those new records need and any other given a value, a row each. --}}
<section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-700/60 dark:bg-gray-800">
    <div class="px-3 py-3 md:px-4">
        <x-heading title="Fields with no column" :level="3" class="mb-1!" />
        <p class="text-sm text-gray-500 dark:text-gray-400">Give a default value to a field the file has no column for. Every new record takes it, and you can change it row by row in the review. A record that already exists keeps its own value.</p>
    </div>
    {{ $getChildSchema() }}
</section>

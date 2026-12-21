@php($reset = \App\Demo\Demo::nextReset())
<div class="bg-blue-50 text-blue-800 dark:bg-blue-900/30 dark:text-blue-200">
    <p class="px-4 sm:px-6 lg:px-8 py-2 text-sm">
        This is the TekStacks demo, shared with everyone trying it. Change anything you like: it is all put back
        <span title="{{ $reset->toIso8601String() }}">{{ $reset->diffForHumans(['parts' => 2, 'join' => ' and ']) }}</span>.
        <a class="font-medium underline" href="{{ config('demo.site_url') }}">Start your own company</a>
    </p>
</div>

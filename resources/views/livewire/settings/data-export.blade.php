@php($card = 'rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800')
<div class="max-w-2xl space-y-6">
    <x-heading title="Data export">
        <p>Download your company's records as spreadsheet files, one per kind of record: equipment, employees, documentation, network, software, services and the rest, with their history. You can include the uploaded files too. The export is prepared in the background and {{ $mailOff ? 'shows here when it is ready' : 'emailed to you as a link' }}.</p>
    </x-heading>

    <section class="{{ $card }} text-sm" @if ($mailOff && $latest?->status === 'pending') wire:poll.10s @endif>
        @if ($latest?->isReady())
            <p class="font-medium text-gray-800 dark:text-gray-100">Your export is ready.</p>
            <p class="mt-1 text-gray-600 dark:text-gray-400">Prepared {{ $latest->completed_at->local()->toDayDateTimeString() }}{{ $latest->requestedBy ? ' for '.$latest->requestedBy->name : '' }}, {{ \Illuminate\Support\Number::fileSize($latest->size ?? 0) }}. Available until {{ $latest->expires_at->local()->toFormattedDateString() }}, then it is deleted.</p>
            <x-filament::button tag="a" href="{{ route('settings.data-export.download', $latest) }}" class="mt-3" icon="heroicon-o-arrow-down-tray">Download</x-filament::button>
        @elseif ($latest?->status === 'pending')
            <p class="font-medium text-gray-800 dark:text-gray-100">Preparing your export.</p>
            <p class="mt-1 text-gray-600 dark:text-gray-400">Asked for {{ $latest->created_at->local()->diffForHumans() }}. {{ $mailOff ? 'It shows here when it is ready.' : 'We will email '.($latest->requestedBy?->email ?? 'you').' when it is ready.' }}</p>
        @else
            @if ($latest?->status === 'failed')
                <p class="mb-3 text-red-700 dark:text-red-400">The last export could not be prepared. Try again, or write to support if it keeps failing.</p>
            @endif
            <p class="text-gray-600 dark:text-gray-400">You can ask for an export once a week. It stays available for {{ \App\Models\DataExport::KEEP_DAYS }} days.</p>
            <div class="mt-3">{{ $this->requestAction }}</div>
            @if ($refusal)<p class="mt-2 text-xs text-gray-500">{{ $refusal }}</p>@endif
        @endif
    </section>
    <x-filament-actions::modals />
</div>

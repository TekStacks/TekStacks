{{-- The row's number, with the box that ticks it unless it is skipped. --}}
@if ($row->skipped)
    <span class="font-medium whitespace-nowrap">Row {{ $row->row }}</span>
@else
    <label class="inline-flex items-center gap-2 py-0.5 font-medium whitespace-nowrap text-gray-800 dark:text-gray-100">
        <input type="checkbox" class="form-checkbox focus-visible:ring-2! focus-visible:ring-blue-500! focus-visible:ring-offset-2! dark:focus-visible:ring-offset-gray-800!" value="{{ $row->public_id }}" wire:model.live="ticked" aria-label="Tick row {{ $row->row }}">
        Row {{ $row->row }}
    </label>
@endif

@props(['label' => 'Upload', 'file' => null, 'primary' => true, 'startUrl' => null, 'title' => null, 'accept' => null, 'named' => true, 'finishing' => 'Saving', 'circuit' => null, 'size' => 'md'])
@php($titleId = 'chunked-upload-title-'.\Illuminate\Support\Str::random(8))
<div x-data="chunkedUpload({ startUrl: @js($startUrl ?? route('files.uploads.start')), fileId: @js($file?->public_id), circuit: @js($circuit?->public_id), finishing: @js($finishing) })" class="inline-block">
    <x-filament::button type="button" x-on:click="open = true" :color="$primary ? 'primary' : 'gray'" :size="$size">{{ $label }}</x-filament::button>
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/40 p-4" x-on:keydown.escape.window="if (! busy) open = false">
        <div role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}" x-trap="open" class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-gray-800" x-on:click.outside="if (! busy) open = false">
            <x-heading :level="2" :title="$title ?? ($file ? 'Upload a new version' : 'Upload a file')" flush id="{{ $titleId }}" />
            <label class="mt-4 flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-600 hover:border-blue-400 focus-within:border-blue-500 focus-within:ring-2 focus-within:ring-blue-500 dark:border-gray-600 dark:text-gray-300"
                   x-on:dragover.prevent x-on:drop.prevent="choose($event)">
                <input type="file" aria-label="Choose a file" class="sr-only" x-on:change="choose($event)" :disabled="busy" @if ($accept) accept="{{ $accept }}" @endif>
                <span x-text="file ? file.name + ' (' + (file.size / 1048576).toFixed(1) + ' MB)' : 'Drop a file here, or click to choose one'"></span>
            </label>
            @if (! $file && $named)
                <div class="mt-4 space-y-3">
                    <input type="text" x-model="name" maxlength="255" placeholder="Name" class="form-input w-full" :disabled="busy">
                    <textarea x-model="description" rows="2" maxlength="2000" placeholder="Description (optional)" class="form-textarea w-full" :disabled="busy"></textarea>
                </div>
            @endif
            <div x-show="busy" class="mt-4">
                <div class="h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700"><div class="h-full bg-blue-500 transition-all" :style="`width: ${progress}%`"></div></div>
                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400" x-text="progress === 100 && finishingText ? finishingText : progress + '% sent'"></p>
            </div>
            <p x-show="error" x-text="error" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-400"></p>
            <div class="mt-5 flex justify-end gap-2">
                <x-filament::button type="button" color="gray" x-on:click="open = false" x-bind:disabled="busy">Cancel</x-filament::button>
                <x-filament::button type="button" x-on:click="upload()" x-bind:disabled="! file || busy">Upload</x-filament::button>
            </div>
        </div>
    </div>
</div>

<div class="border-t border-gray-100 pt-6 dark:border-gray-700/60">
    <p class="text-sm font-medium text-gray-800 dark:text-gray-100">Live preview</p>
    <p class="text-sm text-gray-500 dark:text-gray-400">Exactly what someone who scans a label sees on a phone, for a made up laptop. It follows your changes before you save; nothing is sent from it.</p>
    <iframe src="{{ $src }}" title="Found equipment page preview" wire:key="qr-preview-{{ md5($src) }}"
            class="mx-auto mt-4 block h-[760px] w-full max-w-[390px] rounded-[2rem] border-8 border-gray-800 bg-gray-100 dark:border-gray-600"></iframe>
</div>

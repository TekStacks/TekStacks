@props(['assets', 'draggable' => false])
<div class="flex w-7 shrink-0 gap-0.5 bg-gray-800 p-0.5">
    @foreach ($assets as $asset)
        <div class="relative flex min-w-0 flex-1 items-start justify-center rounded-sm pt-2 bg-gradient-to-r from-gray-300 to-gray-400 hover:from-blue-100 hover:to-blue-200">
            <a href="{{ route('assets.show', $asset) }}" class="absolute inset-0" title="{{ $asset->networkName() }}, {{ $asset->rackPosition() }}"></a>
            <span class="pointer-events-none truncate text-[10px] font-medium text-gray-800 [writing-mode:vertical-rl]">{{ $asset->name ?: $asset->networkName() }}</span>
            @if ($draggable)
                <button type="button" class="absolute bottom-0.5 left-1/2 z-10 -translate-x-1/2 rounded bg-black/50 px-0.5 text-[9px] text-white" title="Move or take out"
                        wire:click="mountAction('editPlacement', { asset: @js($asset->public_id) })">Edit</button>
            @endif
        </div>
    @endforeach
</div>

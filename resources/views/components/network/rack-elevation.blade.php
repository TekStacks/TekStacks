{{-- One face of a rack, top U first. Dimmed rows are full depth things mounted on the other face, which block this one
     too. On the rear, vertical 0U equipment such as PDUs runs down the side rails beside the U positions. --}}
@props(['rack', 'rows', 'draggable' => false, 'face' => 'front', 'verticals' => null])
@php($sides = $face === 'rear' && $verticals ? array_filter($verticals, fn ($list) => $list->isNotEmpty()) : [])
<div {{ $attributes->class(['flex min-w-0 gap-2']) }}>
<div @class(['flex min-w-0 flex-1 flex-col overflow-hidden rounded-md border-y-4 border-gray-700 bg-gray-900 dark:border-gray-600', $rack->type === 'two_post' ? 'border-x-[6px]' : 'border-x-[10px]'])>
    <div class="h-5 shrink-0 bg-gray-700 text-center text-[10px] font-semibold uppercase leading-5 tracking-widest text-gray-100 dark:bg-gray-600">{{ $face === 'front' ? 'Front' : 'Rear' }}</div>
    <div class="flex min-w-0">
    @if (isset($sides['left']))<x-network.rack-side-rail :assets="$sides['left']" :draggable="$draggable" />@endif
    <div x-ref="rows-{{ $face }}" class="relative min-w-0 flex-1" @if ($draggable) @dragover.prevent="over($event, '{{ $face }}')" @drop.prevent="drop('{{ $face }}')" @dragleave.self="outline = null" @endif>
    @foreach ($rows as $row)
        @continue($row['covered'])
        <div class="flex overflow-hidden border-b border-gray-800 last:border-b-0" style="height: {{ $row['span'] * 1.6 }}rem">
            <div class="flex w-8 shrink-0 flex-col justify-center border-r border-gray-800 text-center text-[10px] text-gray-500">
                @for ($u = $row['u']; $u > $row['u'] - $row['span']; $u--)<span>{{ $rack->label($u) }}</span>@endfor
            </div>
            @if ($row['ghost'])
                @php($thing = $row['asset'] ?? $row['item'])
                <div class="m-0.5 flex min-w-0 flex-1 items-center rounded-sm border border-dashed border-gray-600 px-3 text-[11px] text-gray-500" title="Mounted on the {{ $face === 'front' ? 'rear' : 'front' }}, full depth">
                    <span class="truncate" title="{{ $thing->networkName() }}">{{ $thing instanceof \App\Models\Asset ? ($thing->name ?: $thing->networkName()) : $thing->networkName() }}</span>
                </div>
            @elseif ($row['asset'])
                <a href="{{ route('assets.show', $row['asset']) }}" title="Open {{ $row['asset']->networkName() }}{{ $draggable ? ', or drag to move it' : '' }}"
               @if ($draggable) draggable="true" @dragstart="start($event, @js($row['asset']->public_id), {{ $row['span'] }}, @js($row['asset']->rack_depth))" @dragend="end()" @endif
                   class="relative m-0.5 flex min-w-0 flex-1 items-center justify-between gap-2 rounded-sm bg-gradient-to-b from-gray-200 to-gray-300 px-3 text-xs text-gray-800 hover:from-blue-100 hover:to-blue-200 {{ $row['asset']->rack_depth === 'half' ? 'mr-[40%]' : '' }}">
                    @if ($photo = app(\App\Catalog\Library::class)->image($row['asset']->device_model_id, $face))
                        <img src="{{ route('library.image', $photo) }}" alt="" loading="lazy" class="pointer-events-none absolute inset-0 h-full w-full rounded-sm object-fill" data-face-image>
                    @else
                        <span class="truncate text-gray-600">{{ trim(($row['asset']->manufacturer?->name ?? '').' '.($row['asset']->model ?? '')) ?: $row['asset']->networkName() }}</span>
                    @endif
                </a>
            @elseif ($row['item'])
                @php($item = $row['item'])
                <div @if ($draggable) draggable="true" @dragstart="start($event, @js($item->public_id), {{ $row['span'] }}, @js($item->rack_depth))" @dragend="end()" @endif
                     @class(['m-0.5 flex min-w-0 flex-1 items-center gap-2 rounded-sm px-3 text-xs',
                        'border-b-4 border-gray-500 bg-gray-700 text-gray-100' => $item->kind === 'shelf',
                        'bg-[repeating-linear-gradient(90deg,#374151,#374151_3px,#1f2937_3px,#1f2937_6px)] text-gray-300' => $item->kind === 'cable_manager',
                        'bg-gray-800 text-gray-400' => $item->kind === 'blank',
                        'bg-gray-600 text-gray-100' => $item->kind === 'other',
                        'mr-[40%]' => $item->rack_depth === 'half'])>
                    @if ($draggable)
                        <button type="button" class="truncate font-medium hover:underline" data-rack-item="{{ $item->public_id }}" wire:click="mountAction('editItem', { item: @js($item->public_id) })">{{ $item->networkName() }}</button>
                    @else
                        <span class="truncate font-medium">{{ $item->networkName() }}</span>
                    @endif
                    @if ($item->isShelf())
                        <span class="flex min-w-0 flex-1 items-center gap-1 overflow-hidden">
                            @foreach ($item->assets as $onShelf)
                                <a href="{{ route('assets.show', $onShelf) }}" class="truncate rounded bg-gray-200 px-1.5 text-[11px] text-gray-800 hover:bg-blue-100">{{ $onShelf->networkName() }}</a>
                            @endforeach
                        </span>
                        @if ($draggable)
                            <button type="button" class="shrink-0 rounded px-1 text-gray-300 hover:text-white" title="Put equipment on this shelf" wire:click="mountAction('shelve', { item: @js($item->public_id) })">+</button>
                        @endif
                    @endif
                </div>
            @elseif ($row['unusable'])
                <div class="flex flex-1 items-center bg-[repeating-linear-gradient(45deg,transparent,transparent_6px,rgba(255,255,255,0.06)_6px,rgba(255,255,255,0.06)_12px)] px-3 text-[10px] text-gray-500">not usable</div>
            @elseif ($draggable)
                <button type="button" @click="$wire.quickAdd({{ $row['u'] }}, '{{ $face }}')" aria-label="Add an item at U {{ $rack->label($row['u']) }} on the {{ $face }}"
                    class="group m-0.5 flex min-w-0 flex-1 items-center rounded-sm px-3 text-left text-[11px] text-gray-300 hover:bg-gray-700 focus-visible:bg-gray-700 focus-visible:outline-none">
                    <span class="opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100">+ Add</span>
                </button>
            @else
                <div class="flex-1"></div>
            @endif
        </div>
    @endforeach
        @if ($draggable)
            <template x-if="outline && outline.face === '{{ $face }}'">
                <div class="pointer-events-none absolute left-8 right-0 rounded-sm border-2 border-dashed" :class="outline.ok ? 'border-blue-400 bg-blue-400/25' : 'border-red-500 bg-red-500/25'" :style="`top: ${outline.top}px; height: ${outline.height}px`"></div>
            </template>
        @endif
    </div>
    @if (isset($sides['right']))<x-network.rack-side-rail :assets="$sides['right']" :draggable="$draggable" />@endif
    </div>
</div>
    <div class="w-[34%] shrink-0 pt-[calc(4px+1.25rem)] text-xs">
        @foreach ($rows as $row)
            @continue($row['covered'])
            @php($thing = $row['ghost'] ? null : ($row['asset'] ?? $row['item']))
            <div class="flex items-center gap-1.5 overflow-hidden border-b border-transparent" style="height: {{ $row['span'] * 1.6 }}rem">
                @if ($thing instanceof \App\Models\Asset)
                    @if ($thing->rack_role)<span class="shrink-0 rounded bg-violet-600 px-1 text-[10px] font-semibold text-white" title="{{ \App\Models\Asset::RACK_ROLES[$thing->rack_role] ?? '' }}">{{ \App\Models\Asset::RACK_ROLE_SHORT[$thing->rack_role] ?? '' }}</span>@endif
                    <a href="{{ route('assets.show', $thing) }}" class="truncate font-medium text-gray-800 hover:underline dark:text-gray-100" title="{{ $thing->networkName() }}">{{ $thing->name ?: $thing->networkName() }}</a>
                @endif
            </div>
        @endforeach
    </div>
</div>

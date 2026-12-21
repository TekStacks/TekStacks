@props(['layout', 'compact' => false, 'canManage' => false])
@php
    $lagColors = ['bg-sky-400', 'bg-violet-400', 'bg-amber-400', 'bg-pink-400', 'bg-teal-400', 'bg-orange-400'];
    $lagIds = collect($layout)->flatten(2)->map(fn ($p) => $p['port']?->lag_id)->filter()->unique()->values();
@endphp
<div {{ $attributes->class(['inline-flex items-start rounded-lg bg-gray-800 shadow-inner dark:bg-gray-950', 'gap-3 p-2' => $compact, 'gap-5 p-3' => ! $compact]) }}>
    @foreach ($layout as $block)
        <div class="flex flex-col {{ $compact ? 'gap-1' : 'gap-1.5' }}">
            @foreach ($block as $row)
                <div class="flex {{ $compact ? 'gap-1' : 'gap-1.5' }}">
                    @foreach ($row as $p)
                        @php
                            $port = $p['port'];
                            $fiber = (bool) $port?->isFiber();
                            $kind = \App\Models\Port::KINDS[$port?->kind ?? 'rj45'] ?? 'RJ45';
                            $speed = $port?->effectiveSpeed() ?? \App\Models\Port::DEFAULT_SPEEDS['rj45'];
                            $unusual = $fiber || ($port?->speed && $port->speed !== \App\Models\Port::DEFAULT_SPEEDS['rj45']);
                            $classes = [
                                'relative flex shrink-0 flex-col items-center justify-center font-semibold leading-none transition',
                                'h-6 w-6 text-[9px]' => $compact, 'h-9 w-9 text-[10px]' => ! $compact,
                                'rounded-sm' => ! $fiber, 'rounded-none border-2 border-gray-400' => $fiber,
                                'bg-green-500 text-white' => $p['connection'], 'bg-gray-600 text-gray-200' => ! $p['connection'],
                                'hover:bg-green-400' => $p['connection'] && ! $compact, 'hover:bg-gray-500' => ! $p['connection'] && ! $compact,
                                'ring-2 ring-sky-400' => $port?->is_uplink && ! $p['mismatch'],
                                'ring-2 ring-red-500' => $p['mismatch'],
                            ];
                            $lagColor = $port?->lag_id ? $lagColors[$lagIds->search($port->lag_id) % count($lagColors)] : null;
                        @endphp
                        @if ($compact)
                            <div title="Port {{ $p['number'] }}, {{ $kind }} {{ $speed }}{{ $port?->poe ? ' '.\App\Models\Port::POE[$port->poe] : '' }}{{ $p['label'] ? ': '.$p['label'] : ', free' }}{{ $p['mismatch'] ? '. '.$p['mismatch'] : '' }}" @class($classes)>{{ $p['number'] }}</div>
                        @else
                            {{-- The tip is fixed to the window, so the faceplate's scroll box cannot clip it. --}}
                            <div wire:key="port-{{ $p['number'] }}" x-data="{ tip: false, x: 0, y: 0 }"
                                 @mouseenter="const r = $el.getBoundingClientRect(); x = r.left + r.width / 2; y = r.bottom + 8; tip = true"
                                 @mouseleave="tip = false" @focusin="const r = $el.getBoundingClientRect(); x = r.left + r.width / 2; y = r.bottom + 8; tip = true"
                                 @focusout="tip = false" @scroll.window="tip = false">
                                <button type="button" @if ($canManage) wire:click="mountAction('editPort', { number: {{ $p['number'] }} })" @endif
                                    aria-label="Port {{ $p['number'] }}{{ $p['label'] ? ', to '.$p['label'] : ', free' }}"
                                    @class([...$classes, 'cursor-default' => ! $canManage])>
                                    @if ($port?->poe)<span class="absolute right-0.5 top-0.5 h-1.5 w-1.5 rounded-full bg-yellow-400" aria-hidden="true"></span>@endif
                                    @if ($lagColor)<span class="absolute inset-x-1 bottom-0.5 h-0.5 rounded-full {{ $lagColor }}" aria-hidden="true"></span>@endif
                                    <span>{{ $p['number'] }}</span>
                                    @if ($unusual)<span class="mt-0.5 text-[8px] font-normal opacity-80">{{ $fiber && ! $port->speed ? $kind : $speed }}</span>@endif
                                </button>
                                <div x-show="tip" x-cloak :style="`left: ${x}px; top: ${y}px`" role="tooltip"
                                     class="pointer-events-none fixed z-50 w-56 -translate-x-1/2 rounded-md bg-white p-3 text-xs text-gray-700 shadow-lg ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700">
                                    <div class="font-semibold">{{ $port?->label() ?? 'Port '.$p['number'] }}</div>
                                    <div class="text-gray-500">{{ collect([$kind, $speed, \App\Models\Port::POE[$port?->poe] ?? null, \App\Models\Port::TECHNOLOGIES[$port?->technology] ?? null, $port?->is_uplink ? 'Uplink' : null])->filter()->join(' · ') }}</div>
                                    <div class="mt-1">{{ $p['label'] ? 'To '.$p['label'] : 'Free' }}</div>
                                    @if ($port?->vlanSummary())<div class="text-gray-500">{{ $port->vlanSummary() }}</div>@endif
                                    @if ($port?->lag)<div class="text-gray-500">In {{ $port->lag->name }} ({{ \App\Models\Lag::PROTOCOLS[$port->lag->protocol] ?? $port->lag->protocol }})</div>@endif
                                    @if ($p['mismatch'])<div class="mt-1 font-medium text-red-600 dark:text-red-400">{{ $p['mismatch'] }}</div>@endif
                                    @if ($port?->note)<div class="text-gray-500">{{ $port->note }}</div>@endif
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
    @endforeach
</div>

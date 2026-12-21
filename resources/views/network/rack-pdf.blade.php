{{-- dompdf draws tables reliably, so each face is one. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0.45in; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #111827; }
    h1 { font-size: 15pt; margin: 0; }
    .meta { color: #4b5563; margin: 2pt 0 10pt; }
    .faces { width: 100%; border-collapse: separate; border-spacing: 10pt 0; margin: 0 -10pt; }
    .faces > tbody > tr > td { vertical-align: top; width: 50%; }
    .face-title { font-weight: bold; font-size: 9pt; margin-bottom: 3pt; }
    table.rack { width: 100%; border-collapse: collapse; border: 3pt solid #374151; background: #111827; }
    table.rack td { border-bottom: 0.5pt solid #374151; height: 13pt; padding: 0 4pt; color: #e5e7eb; font-size: 7pt; }
    table.rack td.u { width: 16pt; text-align: center; color: #9ca3af; border-right: 0.5pt solid #374151; font-size: 6pt; }
    td.device { background: #d1d5db; color: #111827 !important; font-weight: bold; }
    td.item { background: #4b5563; color: #f9fafb !important; }
    td.ghost { color: #9ca3af !important; font-style: italic; }
    td.unusable { color: #6b7280 !important; }
    .sub { font-weight: normal; color: #4b5563; }
    table.list { width: 100%; border-collapse: collapse; margin-top: 12pt; }
    table.list th { text-align: left; border-bottom: 1pt solid #9ca3af; padding: 2pt 3pt; font-size: 7pt; }
    table.list td { border-bottom: 0.5pt solid #e5e7eb; padding: 2pt 3pt; font-size: 7pt; }
    .foot { margin-top: 10pt; color: #6b7280; font-size: 6.5pt; }
</style>
</head>
<body>
    <h1>{{ $rack->name }}</h1>
    <div class="meta">
        {{ collect([$company, $rack->location?->name, $rack->room?->name])->filter()->join(', ') }}
        &middot; {{ $rack->typeLabel() }} &middot; {{ $rack->height_u }}U, {{ $rack->usedUnits() }}U in use
        @if ($rack->depth_in) &middot; {{ $rack->depth_in }} in deep @endif
    </div>

    <table class="faces"><tbody><tr>
        @foreach ($faces as $title => $face)
            <td>
                <div class="face-title">{{ $title }}</div>
                <table class="rack"><tbody>
                    @foreach ($face as $row)
                        @continue($row['covered'])
                        @php($thing = $row['asset'] ?? $row['item'])
                        <tr>
                            <td class="u" style="height: {{ 13 * $row['span'] }}pt">
                                {{ $row['span'] > 1 ? $rack->label($row['u'] - $row['span'] + 1).'-'.$rack->label($row['u']) : $rack->label($row['u']) }}
                            </td>
                            @if ($row['ghost'])
                                <td class="ghost" style="height: {{ 13 * $row['span'] }}pt">{{ $title === 'Front' ? 'Rear' : 'Front' }}: {{ $thing->networkName() }}</td>
                            @elseif ($row['asset'])
                                <td class="device" style="height: {{ 13 * $row['span'] }}pt">@if ($thing->rack_role)[{{ \App\Models\Asset::RACK_ROLE_SHORT[$thing->rack_role] ?? '' }}] @endif{{ $thing->networkName() }} <span class="sub">{{ trim(($thing->manufacturer?->name ?? '').' '.($thing->model ?? '')) }}{{ $thing->rack_depth === 'half' ? ', half depth' : '' }}</span></td>
                            @elseif ($row['item'])
                                <td class="item" style="height: {{ 13 * $row['span'] }}pt">{{ $thing->networkName() }}@if ($thing->isShelf() && $thing->assets->isNotEmpty()): <span>{{ $thing->assets->map->networkName()->join(', ') }}</span>@endif</td>
                            @else
                                <td class="{{ $row['unusable'] ? 'unusable' : '' }}">{{ $row['unusable'] ? 'not usable' : '' }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody></table>
                @if ($title === 'Rear')
                    @foreach ($verticals as $side => $list)
                        @if ($list->isNotEmpty())<div class="sub">{{ ucfirst($side) }} side rail, 0U: {{ $list->map->networkName()->join(', ') }}</div>@endif
                    @endforeach
                @endif
            </td>
        @endforeach
    </tr></tbody></table>

    @if ($rows->isNotEmpty())
        <table class="list">
            <thead><tr><th>Position</th><th>Face</th><th>Asset tag</th><th>Name</th><th>Make and model</th><th>Serial number</th><th>IP addresses</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['Position'] }}</td>
                        <td>{{ $row['Face'] }}</td>
                        <td>{{ $row['Asset tag'] }}</td>
                        <td>{{ $row['Kind'] === 'Equipment' ? $row['Name or hostname'] : trim($row['Kind'].($row['Name or hostname'] ? ': '.$row['Name or hostname'] : '')) }}</td>
                        <td>{{ trim(($row['Make'] ?? '').' '.($row['Model'] ?? '')) }}</td>
                        <td>{{ $row['Serial number'] }}</td>
                        <td>{{ $row['IP addresses'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="foot">From TekStacks, {{ now()->local()->toDayDateTimeString() }}. U {{ $rack->numbering === 'top' ? '1 is the top' : '1 is the bottom' }}.</div>
</body>
</html>

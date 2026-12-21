@php
    $pad = 0.06;
    $qr = min($h - 2 * $pad, $w * 0.24);
    $textWidth = $w - 3 * $pad - $qr;
    // Short tags (DYMO address labels) keep the type tight so five or six lines fit under the heading.
    $heading = $h < 1.5 ? max(8, $h * 10.5) : min(20, $h * 9);
    $small = $h < 1.5 ? max(6, $h * 5.6) : min(11, $h * 4.5);
    $tall = $h >= 1.1;
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    * { margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; color: #000; }
    .label { width: {{ $w }}in; height: {{ $h }}in; overflow: hidden; page-break-after: always; position: relative; }
    .label:last-child { page-break-after: auto; }
    .qr { position: absolute; left: {{ $pad }}in; top: {{ ($h - $qr) / 2 }}in; width: {{ $qr }}in; height: {{ $qr }}in; }
    .body { position: absolute; top: {{ $pad }}in; left: {{ 2 * $pad + $qr }}in; width: {{ $textWidth }}in; }
    .heading { font-size: {{ $heading }}pt; font-weight: bold; line-height: 1.05; }
    .tag { font-size: {{ $heading * 0.8 }}pt; font-weight: bold; letter-spacing: 0.03em; line-height: 1.2; margin-top: 0.02in; }
    .line { font-size: {{ $small }}pt; line-height: 1.1; white-space: nowrap; overflow: hidden; }
</style>
</head>
<body>
@foreach ($tags as $t)
    <div class="label">
        <img class="qr" src="{{ $t['qr'] }}">
        <div class="body">
            <div class="heading">{{ $t['heading'] }}</div>
            <div class="tag">{{ $t['tag'] }}</div>
            @if ($tall)
                @foreach ($t['lines'] as $line)<div class="line">{{ $line }}</div>@endforeach
            @endif
        </div>
    </div>
@endforeach
</body>
</html>

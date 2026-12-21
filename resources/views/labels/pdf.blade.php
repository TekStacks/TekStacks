@php
    $w = $template->width_in;
    $h = $template->height_in;
    $scale = min($h, $textWidth / 1.8);
    $small = max(4.5, min(7, $scale * 7.5));
    $large = max(7, min(12, $scale * 12));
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
    .qr { position: absolute; left: {{ $pad }}in; top: {{ ($h - $qrSide) / 2 }}in; width: {{ $qrSide }}in; height: {{ $qrSide }}in; }
    .body { position: absolute; top: {{ $pad }}in; right: {{ $pad }}in; width: {{ $textWidth }}in; text-align: center; }
    .small { font-size: {{ $small }}pt; line-height: 1.15; overflow: hidden; }
    .tag { font-size: {{ $large }}pt; font-weight: bold; letter-spacing: 0.04em; line-height: 1.2; }
    .bars { height: {{ max(0.2, $h * 0.36) }}in; }
    .logo { height: {{ max(0.12, $h * 0.16) }}in; max-width: {{ $textWidth }}in; }
</style>
</head>
<body>
@foreach ($labels as $label)
    <div class="label">
        @if ($label['qr'])<img class="qr" src="{{ $label['qr'] }}">@endif
        <div class="body">
            @if ($label['logo'])<img class="logo" src="{{ $label['logo'] }}">@endif
            @foreach (array_slice($label['lines'], 0, 1) as $line)<div class="small">{{ $line }}</div>@endforeach
            @if ($label['barcode'])<img class="bars" style="width: {{ $label['barcode_width'] }}in" src="{{ $label['barcode'] }}">@endif
            <div class="tag">{{ $label['tag'] }}</div>
            @foreach (array_slice($label['lines'], 1) as $line)<div class="small">{{ $line }}</div>@endforeach
        </div>
    </div>
@endforeach
</body>
</html>

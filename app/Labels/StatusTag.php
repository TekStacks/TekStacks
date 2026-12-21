<?php

namespace App\Labels;

use App\Assets\AssetStatus;
use App\Filament\Action;
use App\Models\Asset;
use App\Models\AssetShareCode;
use App\Models\Checklist;
use App\Models\User;
use App\Tenancy\Tenancy;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Temporary paper tags that say what a device is waiting for: ready to deploy, a loaner due back, wipe before disposal,
 * wiped and ready for disposal. Read from the record each time it prints, on every plan. A PDF at the label's exact
 * size for a DYMO or any driver, or ZPL for a Zebra.
 */
final class StatusTag
{
    public const KINDS = [
        'ready' => 'Ready to deploy',
        'loaner' => 'Loaner',
        'to_wipe' => 'Wipe before disposal',
        'wiped' => 'Wiped, ready for disposal',
    ];

    public const HEADINGS = [
        'ready' => 'READY TO DEPLOY',
        'loaner' => 'LOANER',
        'to_wipe' => 'WIPE BEFORE DISPOSAL',
        'wiped' => 'WIPED: READY FOR DISPOSAL',
    ];

    /** width x height in inches => name. DYMO's address label is the default: room for the details. */
    public const SIZES = [
        '3.5x1.13' => 'DYMO 30252 address, 1 1/8 x 3 1/2 in',
        '4x2.31' => 'DYMO 30256 shipping, 2 5/16 x 4 in',
        '2.13x1' => 'DYMO 2 1/8 x 1 in (heading and tag only)',
        '4x2' => 'Zebra 4 x 2 in',
    ];

    public const DEFAULT_SIZE = '3.5x1.13';

    public function __construct(private readonly LabelRenderer $renderer) {}

    /** The tag a device's state calls for, or null when none fits (disposed, or assigned for good). */
    public static function suggest(Asset $asset): ?string
    {
        if ($asset->isDisposed()) {
            return null;
        }
        if ($asset->data_sanitized_at) {
            return 'wiped';
        }
        if (self::retirement($asset)) {
            return 'to_wipe';
        }
        $custody = $asset->currentCustody;
        if ($custody && $custody->employee_id && ($custody->due_back_on || $asset->is_loaner)) {
            return 'loaner';
        }

        return $asset->status === AssetStatus::InStock ? 'ready' : null;
    }

    /** An open checklist on the device whose wipe step is not ticked yet. */
    private static function retirement(Asset $asset): ?Checklist
    {
        return Checklist::where('subject_type', $asset->getMorphClass())->where('subject_id', $asset->getKey())
            ->whereNull('completed_at')->whereNull('cancelled_at')
            ->whereHas('items', fn ($q) => $q->where('does', 'wipe')->whereNull('done_at'))
            ->with('starter')->latest('id')->first();
    }

    /**
     * What a tag says under its heading, empty lines left out.
     *
     * @return list<string>
     */
    public function lines(Asset $asset, string $kind, ?User $by = null, ?string $for = null): array
    {
        $model = trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? ''));
        $serial = $asset->serial_number ? 'S/N '.$asset->serial_number : null;
        $day = fn ($date) => $date?->local()->format('M j, Y');

        $lines = match ($kind) {
            // Most important first: a short tag shows as many lines as fit.
            'ready' => [
                $model ?: null,
                filled($for) ? 'For '.trim($for) : null,
                $serial,
                // The CPU stays on the record: memory and storage are what a deploy tag gets asked about.
                implode(' · ', array_filter([$asset->specs['os'] ?? null, $asset->specs['ram'] ?? null,
                    // "256 GB NVMe SSD" prints as "256 GB": the size is what fits.
                    preg_match('/^\d+(\.\d+)?\s*[GT]B/i', (string) ($asset->specs['storage'] ?? ''), $m) ? $m[0] : ($asset->specs['storage'] ?? null)])) ?: null,
                'Staged '.$day(now()).($by ? ' by '.$by->name : ''),
            ],
            'loaner' => [
                $model ?: null,
                ($holder = $asset->currentCustody?->employee?->name) ? 'Lent to '.$holder : null,
                $asset->currentCustody?->due_back_on ? 'Due back '.$asset->currentCustody->due_back_on->format('l, M j') : null,
                'Return to '.(app(Tenancy::class)->tenant()->settings['qr_public_contact'] ?? 'IT'),
            ],
            'to_wipe' => [
                $model ?: null,
                $serial,
                ($retiring = self::retirement($asset))
                    ? 'Retirement started '.$day($retiring->created_at).($retiring->starter ? ' by '.$retiring->starter->name : '')
                    // No checklist means no retirement start to state: say only when and by whom it was printed.
                    : 'Printed '.$day(now()).($by ? ' by '.$by->name : ''),
                'Do not reuse or sell until the drive is wiped',
            ],
            'wiped' => [
                $model ?: null,
                $serial,
                $asset->data_sanitized_at ? 'Wiped '.$day($asset->data_sanitized_at).($asset->sanitizedBy ? ' by '.$asset->sanitizedBy->name : '') : 'Wipe not recorded',
                $asset->data_sanitization_method,
            ],
        };

        return array_values(array_filter($lines, filled(...)));
    }

    /** @return array{0: float, 1: float} width and height in inches */
    public static function dimensions(string $size): array
    {
        $size = array_key_exists($size, self::SIZES) ? $size : self::DEFAULT_SIZE;
        [$w, $h] = array_map('floatval', explode('x', $size));

        // Fractional DYMO sizes are kept to two decimals in the key; draw them at their real size.
        return [$w, match ($h) {
            1.13 => 1.125, 2.31 => 2.3125, default => $h
        }];
    }

    /**
     * One tag per device, each of the kind its state calls for unless $kind names one.
     *
     * @param  Collection<int, Asset>  $assets
     */
    public function pdf(Collection $assets, ?string $kind, string $size, ?User $by = null, ?string $for = null): string
    {
        [$w, $h] = self::dimensions($size);
        $tags = $this->tags($assets, $kind, $by, $for)->map(fn (array $tag) => [...$tag,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->renderer->qrSvg($tag['url']))]);

        return Pdf::loadView('labels.status-tag', ['tags' => $tags, 'w' => $w, 'h' => $h])
            ->setPaper([0, 0, $w * 72, $h * 72])->output();
    }

    /** @param  Collection<int, Asset>  $assets */
    public function zpl(Collection $assets, ?string $kind, string $size, int $dpi = 203, ?User $by = null, ?string $for = null): string
    {
        [$w, $h] = self::dimensions($size);
        $width = (int) round($w * $dpi);
        $height = (int) round($h * $dpi);
        $margin = (int) round($dpi * 0.06);
        $clean = fn (string $value) => str_replace(['^', '~'], '', $value);

        return $this->tags($assets, $kind, $by, $for)->map(function (array $tag) use ($width, $height, $margin, $dpi, $clean) {
            $side = $height - 2 * $margin;
            $magnification = max(1, min(10, intdiv($side, 33)));
            $left = $margin + 33 * $magnification + $margin;
            $area = $width - $left - $margin;
            $heading = (int) round($dpi * min(0.2, $height / $dpi * 0.2));
            $small = (int) round($dpi * min(0.11, $height / $dpi * 0.11));
            $out = ['^XA', '^CI28', "^PW{$width}", "^LL{$height}",
                "^FO{$margin},{$margin}^BQN,2,{$magnification}^FDLA,".$clean($tag['url']).'^FS'];
            $y = $margin;
            $out[] = "^FO{$left},{$y}^FB{$area},2,0,L^A0N,{$heading},{$heading}^FD".$clean($tag['heading']).'^FS';
            $y += $heading + 6;
            $out[] = "^FO{$left},{$y}^A0N,{$heading},{$heading}^FD".$clean($tag['tag']).'^FS';
            $y += $heading + 4;
            foreach ($tag['lines'] as $line) {
                if ($y + $small > $height - $margin) {
                    break;
                }
                $out[] = "^FO{$left},{$y}^FB{$area},1,0,L^A0N,{$small},{$small}^FD".$clean($line).'^FS';
                $y += $small + 3;
            }
            $out[] = '^XZ';

            return implode("\n", $out);
        })->implode("\n");
    }

    /**
     * @param  Collection<int, Asset>  $assets  @return Collection<int, array{heading: string, tag: string, lines:
     *                                          list<string>, url: string}>
     */
    private function tags(Collection $assets, ?string $kind, ?User $by, ?string $for): Collection
    {
        return $assets->map(function (Asset $asset) use ($kind, $by, $for) {
            $chosen = array_key_exists((string) $kind, self::KINDS) ? $kind : (self::suggest($asset) ?? 'ready');

            return ['heading' => self::HEADINGS[$chosen], 'tag' => $asset->asset_tag ?: $asset->displayName(),
                'lines' => $this->lines($asset, $chosen, $by, $for), 'url' => AssetShareCode::url($asset)];
        })->values();
    }

    /** The PDF or ZPL as a download, named for the device or the batch. @param  Collection<int, Asset>  $assets */
    public function download(Collection $assets, array $data, ?User $by): StreamedResponse
    {
        $kind = array_key_exists($data['kind'] ?? '', self::KINDS) ? $data['kind'] : null;
        $size = $data['size'] ?? self::DEFAULT_SIZE;
        $for = filled($data['for'] ?? null) ? trim($data['for']) : null;
        $zpl = ($data['format'] ?? 'pdf') === 'zpl';
        $body = $zpl ? $this->zpl($assets, $kind, $size, (int) ($data['dpi'] ?? 203), $by, $for) : $this->pdf($assets, $kind, $size, $by, $for);
        $name = 'status-tag-'.($assets->count() === 1 ? ($assets->first()->asset_tag ?: 'device') : now()->local()->format('Y-m-d-His')).($zpl ? '.zpl' : '.pdf');

        return response()->streamDownload(fn () => print ($body), $name, ['Content-Type' => $zpl ? 'text/plain; charset=utf-8' : 'application/pdf']);
    }

    /** @return list<Component> */
    public static function fields(?Asset $one = null): array
    {
        $suggested = $one ? self::suggest($one) : null;

        return [
            Select::make('kind')->label('Tag')->live()->selectablePlaceholder($one === null)
                ->placeholder('What each piece of equipment is waiting for')
                ->options(self::KINDS)->default($one ? ($suggested ?? 'ready') : null)
                ->helperText($one && $suggested ? 'Suggested from where it is: '.self::KINDS[$suggested].'.' : null),
            TextInput::make('for')->label('For')->maxLength(80)->placeholder('Who it is for, if you know')
                ->visible(fn (Get $get) => $get('kind') === 'ready'),
            Select::make('size')->label('Label')->options(self::SIZES)->default(self::DEFAULT_SIZE)->required()->selectablePlaceholder(false),
            Radio::make('format')->label('File')->required()->default('pdf')->live()->options([
                'pdf' => 'PDF, for a DYMO or any printer: print at actual size',
                'zpl' => 'ZPL, for a Zebra printer',
            ]),
            Select::make('dpi')->label('Printer resolution')->options([203 => '203 dpi', 300 => '300 dpi', 600 => '600 dpi'])->default(203)
                ->selectablePlaceholder(false)->visible(fn (Get $get) => $get('format') === 'zpl'),
        ];
    }

    /** An equipment page: its own tag, the one its state calls for picked to start with. */
    public static function oneAction(callable $asset): Action
    {
        return Action::make('printStatusTag')->label('Print status tag')->color('gray')
            // Printing tags is bench work: whoever stages, lends and checks equipment in (assign), not viewers.
            ->visible(fn () => auth()->user()->can('assign', $asset()))
            ->modalDescription('A temporary paper tag saying what this equipment is waiting for, with its QR code.')
            ->schema(fn () => self::fields($asset()))
            ->modalSubmitActionLabel('Print')
            ->action(fn (array $data, self $tags) => $tags->download(collect([$asset()->loadMissing(['manufacturer', 'currentCustody.employee', 'sanitizedBy'])]), $data, auth()->user()));
    }

    /** A list's selection: each device's own tag unless one is picked for all. */
    public static function bulkAction(): BulkAction
    {
        return BulkAction::make('printStatusTags')->label('Print status tags')->icon('heroicon-o-tag')
            ->visible(fn () => auth()->user()->can('assets.assign'))
            ->modalDescription('One tag for each piece of equipment. Leave Tag empty and each gets the tag for where it is.')
            ->schema(fn () => self::fields())
            ->modalSubmitActionLabel('Print')
            ->action(fn (Collection $assets, array $data, self $tags) => $tags->download(
                $assets->reject(fn (Asset $a) => $a->isDisposed())->load(['manufacturer', 'currentCustody.employee', 'sanitizedBy'])->values(), $data, auth()->user()))
            ->deselectRecordsAfterCompletion();
    }
}

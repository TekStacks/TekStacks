<?php

namespace App\Labels;

use App\Branding\CompanyLogo;
use App\Models\Asset;
use App\Models\AssetShareCode;
use App\Models\LabelTemplate;
use App\Models\Organization;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Picqer\Barcode\BarcodeGeneratorPNG;

/**
 * Asset labels from one template, as a PDF at the exact label size (any printer, through its driver) or as ZPL for
 * Zebra printers, with the barcode drawn on whole printer dots.
 */
final class LabelRenderer
{
    /** A fixed QR target instead of each equipment's link, for the marketing label image only (demo:shots). */
    private ?string $qrOverride = null;

    public function withQrContent(string $content): self
    {
        $copy = clone $this;
        $copy->qrOverride = $content;

        return $copy;
    }

    /** The text lines a template prints for an asset, in order, empty ones left out. @return list<string> */
    public function lines(Asset $asset, LabelTemplate $template): array
    {
        $tenant = app(Tenancy::class)->tenant();
        // A client's equipment is the client's; the company that looks after it can say so.
        $client = $tenant->managesClients() && (int) $asset->organization_id !== (int) $tenant->defaultOrganization()->getKey()
            ? Organization::withoutGlobalScope(TenantScope::class)->find($asset->organization_id) : null;

        return array_values(array_filter(array_map(fn (string $key) => match ($key) {
            'owner' => 'Property of '.($client?->name ?? $tenant->name),
            // The short name from Branding, where the full one does not fit; a client keeps its name.
            'owner_short' => 'Property of '.($client?->name ?? $tenant->shortName()),
            'managed_by' => $client ? 'Managed by '.$tenant->name : null,
            'type' => $asset->type?->name,
            'make_model' => trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? '')) ?: null,
            'serial' => $asset->serial_number ? 'S/N '.$asset->serial_number : null,
            'name' => $asset->name,
            'free_text' => $template->free_text,
            default => null,   // the logo is drawn, not written
        }, $template->lines ?? []), filled(...)));
    }

    /** What the QR code holds: the equipment's permanent link on app.tekstacks.com. */
    public function qrContent(Asset $asset): string
    {
        return $this->qrOverride ?? AssetShareCode::url($asset);
    }

    /** @param  Collection<int, Asset>  $assets */
    public function pdf(Collection $assets, LabelTemplate $template): string
    {
        $pad = 0.05;
        $qrSide = $template->code === 'code128' ? 0.0 : min($template->height_in - 2 * $pad, $template->width_in * 0.4);
        $textWidth = $template->width_in - 2 * $pad - ($qrSide > 0 ? $qrSide + $pad : 0);
        // The light background logo, since labels are white: square when its space is (labels/pdf: as tall as 16
        // percent of the label, as wide as the text) no more than twice as wide as tall.
        $logoPng = in_array('logo', $template->lines ?? [], true)
            ? CompanyLogo::png(app(Tenancy::class)->tenant(), CompanyLogo::forLabel($textWidth, max(0.12, $template->height_in * 0.16))) : null;
        $logo = $logoPng ? 'data:image/png;base64,'.base64_encode($logoPng) : null;
        $labels = $assets->map(function (Asset $asset) use ($template, $textWidth, $logo) {
            $png = $template->code !== 'qr' ? (new BarcodeGeneratorPNG)->getBarcode($asset->asset_tag, BarcodeGeneratorPNG::TYPE_CODE_128, 3, 90) : null;
            // 13 mil bars (4 dots at 300 dpi) when they fit, leaving a quiet zone of at least 6 percent each side.
            $modules = $png ? intdiv(getimagesizefromstring($png)[0], 3) : 0;

            return [
                'tag' => $asset->asset_tag,
                'lines' => $this->lines($asset, $template),
                'barcode' => $png ? 'data:image/png;base64,'.base64_encode($png) : null,
                'barcode_width' => $png ? round(min($modules * 0.013, $textWidth * 0.88), 3) : 0,
                'qr' => $template->code !== 'code128' ? 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($this->qrContent($asset))) : null,
                'logo' => $logo,
            ];
        });

        return Pdf::loadView('labels.pdf', ['labels' => $labels, 'template' => $template, 'pad' => $pad, 'qrSide' => $qrSide, 'textWidth' => $textWidth])
            ->setPaper([0, 0, $template->width_in * 72, $template->height_in * 72])
            ->output();
    }

    /** @param  Collection<int, Asset>  $assets */
    public function zpl(Collection $assets, LabelTemplate $template): string
    {
        return $assets->map(fn (Asset $asset) => $this->zplLabel($asset, $template))->implode("\n");
    }

    private function zplLabel(Asset $asset, LabelTemplate $template): string
    {
        $dpi = $template->dpi;
        $width = (int) round($template->width_in * $dpi);
        $height = (int) round($template->height_in * $dpi);
        $margin = (int) round($dpi * 0.06);
        $lines = $this->lines($asset, $template);
        $tag = (string) $asset->asset_tag;
        $out = ['^XA', '^CI28', "^PW{$width}", "^LL{$height}"];

        // A QR code fills a square on the left; the text and any barcode take the rest.
        $left = $margin;
        if ($template->code !== 'code128') {
            $side = $height - 2 * $margin;
            $magnification = max(1, min(10, intdiv($side, 33)));
            $out[] = "^FO{$margin},{$margin}^BQN,2,{$magnification}^FDLA,".self::zplText($this->qrContent($asset)).'^FS';
            $left = $margin + 33 * $magnification + $margin;
        }
        $area = $width - $left - $margin;

        $small = (int) round($dpi * 0.075);
        $large = (int) round($dpi * 0.12);
        $y = $margin;
        $text = fn (string $value, int $size) => "^FO{$left},{$y}^FB{$area},1,0,C^A0N,{$size},{$size}^FD".self::zplText($value).'^FS';

        if (in_array('logo', $template->lines ?? [], true) && ($logo = CompanyLogo::zpl(app(Tenancy::class)->tenant(), $area, (int) round($dpi * 0.16), CompanyLogo::forLabel($area, $dpi * 0.16)))) {
            [$graphic, $logoWidth] = $logo;
            $out[] = '^FO'.($left + intdiv($area - $logoWidth, 2)).",{$y}".$graphic.'^FS';
            $y += (int) round($dpi * 0.16) + 4;
        }

        foreach (array_slice($lines, 0, 1) as $line) {
            $out[] = $text($line, $small);
            $y += $small + 4;
        }
        if ($template->code !== 'qr') {
            // Code 128 B: 11 modules a character plus start, check and stop, and a 10 module quiet zone each side.
            $modules = 11 * (strlen($tag) + 3) + 2 + 20;
            $module = max(1, min(4, intdiv($area, $modules)));
            $barHeight = max((int) round($dpi * 0.25), $height - $y - $large - $small * max(0, count($lines) - 1) - 2 * $margin);
            $x = $left + max(0, intdiv($area - ($modules - 20) * $module, 2));
            $out[] = "^BY{$module}^FO{$x},{$y}^BCN,{$barHeight},N,N,N^FD".self::zplText($tag).'^FS';
            $y += $barHeight + 4;
        }
        $out[] = $text($tag, $large);
        $y += $large + 4;
        foreach (array_slice($lines, 1) as $line) {
            $out[] = $text($line, $small);
            $y += $small + 4;
        }
        $out[] = '^XZ';

        return implode("\n", $out);
    }

    /** ZPL treats ^ and ~ as commands; they cannot appear in field data. */
    private static function zplText(string $value): string
    {
        return str_replace(['^', '~'], ['', ''], $value);
    }

    public function qrSvg(string $content): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(240, 0), new SvgImageBackEnd)))->writeString($content);
    }
}

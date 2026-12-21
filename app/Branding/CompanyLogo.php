<?php

namespace App\Branding;

use App\Auth\Actor;
use App\Models\Tenant;
use App\Writes\Authorize;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A company's logo, in four slots: wide and square, each for light and dark backgrounds. Wide for light backgrounds is
 * the one every other slot falls back to. Shown in the app and on its sign in page by theme, and printable on labels
 * (the light background versions). Uploads are redrawn as a PNG, so what is served is always a plain image whatever was
 * uploaded. Kept on the private attachments disk and served by the company's host. Storing or removing one needs
 * settings.manage; the demo seeder is the system.
 */
final class CompanyLogo
{
    public const MAX_PIXELS_SIDE = 4000;

    /** Each slot, as Settings names it. */
    public const SLOTS = [
        'wide_light' => 'Wide on light',
        'wide_dark' => 'Wide on dark',
        'square_light' => 'Square on light',
        'square_dark' => 'Square on dark',
    ];

    /** What each slot shows when it has no logo of its own, in order. */
    public const FALLBACKS = [
        'wide_light' => [],
        'wide_dark' => ['wide_light'],
        'square_light' => ['wide_light'],
        'square_dark' => ['square_light', 'wide_dark', 'wide_light'],
    ];

    /** The largest a stored logo is drawn, [width, height]. */
    private const BOX = ['wide' => [800, 240], 'square' => [512, 512]];

    /** Where a slot is kept in the company's settings: the wide light logo under the key a single logo was kept at. */
    private static function key(string $slot): string
    {
        return $slot === 'wide_light' ? 'logo' : 'logo_'.$slot;
    }

    private static function slot(string $slot): string
    {
        return isset(self::SLOTS[$slot]) ? $slot : throw new InvalidArgumentException("No logo slot {$slot}.");
    }

    /** The slot's own stored file, without falling back. */
    public static function path(Tenant $tenant, string $slot = 'wide_light'): ?string
    {
        $path = $tenant->settings[self::key(self::slot($slot))]['path'] ?? null;

        return $path && Storage::disk('attachments')->exists($path) ? $path : null;
    }

    /** The slot whose file a slot shows: its own, or the first fallback that has one; null with no logo at all. */
    public static function resolve(Tenant $tenant, string $slot = 'wide_light'): ?string
    {
        foreach ([self::slot($slot), ...self::FALLBACKS[$slot]] as $candidate) {
            if (self::path($tenant, $candidate) !== null) {
                return $candidate;
            }
        }

        return null;
    }

    /** The address of what a slot shows, the fallback's own address when it falls back, so it is cached once. */
    public static function url(Tenant $tenant, string $slot = 'wide_light'): ?string
    {
        $shown = self::resolve($tenant, $slot);

        return $shown === null ? null : $tenant->url('/branding/logo/'.$shown.'?v='.($tenant->settings[self::key($shown)]['version'] ?? '1'));
    }

    /** @return array<string, ?string> every slot's address, as the sidebar swaps them in place */
    public static function urls(Tenant $tenant): array
    {
        return collect(array_keys(self::SLOTS))->mapWithKeys(fn (string $slot) => [$slot => self::url($tenant, $slot)])->all();
    }

    public static function store(?Actor $actor, Tenant $tenant, UploadedFile $file, string $slot = 'wide_light'): void
    {
        Authorize::to($actor, 'settings.manage');
        self::slot($slot);
        if ($slot !== 'wide_light' && self::path($tenant, 'wide_light') === null) {
            throw new InvalidArgumentException('Add the wide on light logo first. The others fall back to it.');
        }
        // Decoding a huge image takes memory in proportion to its pixels, whatever the file size.
        [$w, $h] = @getimagesize($file->getRealPath()) ?: [0, 0];
        if ($w > self::MAX_PIXELS_SIDE || $h > self::MAX_PIXELS_SIDE) {
            throw new InvalidArgumentException('That image is too large. Use one under '.self::MAX_PIXELS_SIDE.' pixels on each side.');
        }
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($image === false) {
            throw new InvalidArgumentException('That file is not an image TekStacks can read. Use a PNG, JPEG or WebP.');
        }

        [$maxWidth, $maxHeight] = self::BOX[str_starts_with($slot, 'square') ? 'square' : 'wide'];
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxWidth / $width, $maxHeight / $height);
        $out = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $width, $height);

        ob_start();
        imagepng($out);
        $png = (string) ob_get_clean();

        self::forget($tenant, $slot);
        $path = 'logos/'.$tenant->getKey().'-'.Str::random(12).'.png';
        Storage::disk('attachments')->put($path, $png);
        $tenant->forceFill(['settings' => [...($tenant->settings ?? []), self::key($slot) => ['path' => $path, 'version' => Str::random(8)]]])->save();
    }

    /** Removes one slot's logo. The wide light one goes last: the others fall back to it. */
    public static function remove(?Actor $actor, Tenant $tenant, string $slot = 'wide_light'): void
    {
        Authorize::to($actor, 'settings.manage');
        self::slot($slot);
        if ($slot === 'wide_light' && collect(array_keys(self::SLOTS))->contains(fn (string $s) => $s !== 'wide_light' && self::path($tenant, $s) !== null)) {
            throw new InvalidArgumentException('Remove the other logos first. They fall back to this one.');
        }
        self::forget($tenant, $slot);
    }

    /** Every slot gone, for removing a company (the demo seeder). */
    public static function removeAll(?Actor $actor, Tenant $tenant): void
    {
        Authorize::to($actor, 'settings.manage');
        foreach (array_keys(self::SLOTS) as $slot) {
            self::forget($tenant, $slot);
        }
    }

    private static function forget(Tenant $tenant, string $slot): void
    {
        if ($path = $tenant->settings[self::key($slot)]['path'] ?? null) {
            Storage::disk('attachments')->delete($path);
        }
        $settings = $tenant->settings ?? [];
        if (array_key_exists(self::key($slot), $settings)) {
            unset($settings[self::key($slot)]);
            $tenant->forceFill(['settings' => $settings])->save();
        }
    }

    /** What a slot shows, as raw PNG bytes, or null. */
    public static function png(Tenant $tenant, string $slot = 'wide_light'): ?string
    {
        $shown = self::resolve($tenant, $slot);

        return $shown ? Storage::disk('attachments')->get(self::path($tenant, $shown)) : null;
    }

    /** The slot's own file as raw PNG bytes, without falling back, for /branding/logo/{slot}. */
    public static function ownPng(Tenant $tenant, string $slot): ?string
    {
        $path = isset(self::SLOTS[$slot]) ? self::path($tenant, $slot) : null;

        return $path ? Storage::disk('attachments')->get($path) : null;
    }

    /**
     * Which light background logo a label prints in a space $width by $height (any unit): square when the space is no
     * more than twice as wide as it is tall, wide otherwise.
     */
    public static function forLabel(float $width, float $height): string
    {
        return $height > 0 && $width / $height <= 2 ? 'square_light' : 'wide_light';
    }

    /**
     * A slot's logo as a ZPL graphic field fitted to $maxWidth by $height printer dots, each dot black where the logo
     * is dark and opaque. Returns [the ^GFA command, its width in dots], or null without a logo.
     *
     * @return array{0: string, 1: int}|null
     */
    public static function zpl(Tenant $tenant, int $maxWidth, int $height, string $slot = 'wide_light'): ?array
    {
        $png = self::png($tenant, $slot);
        $image = $png ? @imagecreatefromstring($png) : false;
        if ($image === false) {
            return null;
        }
        $scale = min($maxWidth / imagesx($image), $height / imagesy($image));
        $w = max(1, (int) floor(imagesx($image) * $scale));
        $h = max(1, (int) floor(imagesy($image) * $scale));
        $small = imagecreatetruecolor($w, $h);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image));

        $bytesPerRow = (int) ceil($w / 8);
        $hex = '';
        for ($y = 0; $y < $h; $y++) {
            for ($byte = 0; $byte < $bytesPerRow; $byte++) {
                $bits = 0;
                for ($bit = 0; $bit < 8; $bit++) {
                    $x = $byte * 8 + $bit;
                    if ($x < $w) {
                        $rgb = imagecolorat($small, $x, $y);
                        $luma = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
                        $bits |= ($luma < 128 ? 1 : 0) << (7 - $bit);
                    }
                }
                $hex .= sprintf('%02X', $bits);
            }
        }
        $total = $bytesPerRow * $h;

        return ["^GFA,{$total},{$total},{$bytesPerRow},{$hex}", $w];
    }
}

<?php

namespace App\Catalog;

use App\Models\DeviceModel;
use App\Models\DeviceModelImage;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Rack face images for the device catalog: checked, re-encoded as WebP no wider than 1,200 pixels (which also drops
 * whatever metadata the original carried) and stored on the platform's attachments disk, which is TekStacks' S3 in
 * production, never a company's own bucket. The core's library import stores them here; uploads and their verification
 * are the shared library's.
 */
class RackImages
{
    public const DISK = 'attachments';

    public const MAX_WIDTH = 1200;

    public const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

    public const MAX_UPLOAD_SIDE = 5000;

    /** A rack unit is 1.75 in tall and a rack face about 19 in wide: the shape an image of N units should have. */
    private const WIDTH_PER_UNIT_HEIGHT = 19 / 1.75;

    /**
     * Checks an image is what it says and the shape of a rack face, re-encodes it and stores it.
     *
     * @throws ValidationException
     */
    public function store(DeviceModel $entry, string $face, string $bytes, string $source, ?Tenant $company = null, ?string $sha = null): DeviceModelImage
    {
        abort_unless(isset(DeviceModelImage::FACES[$face]), 422);
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['image' => 'Use a PNG, JPEG or WebP image.']);
        }
        [$width, $height] = $info;
        // The library's images were reviewed where they are published; the size and shape checks are for uploads.
        $strict = $source !== 'library';
        if ($strict && ($width < 300 || $height < 20)) {
            throw ValidationException::withMessages(['image' => 'The image must be at least 300 pixels wide.']);
        }
        // Decoding takes memory in proportion to pixels, whatever the file size. Some library cable managers are drawn
        // over 20,000 pixels wide; past 25,000 or 100 megapixels is refused, to bound memory.
        if ($width > 25000 || $height > 25000 || $width * $height > 100_000_000) {
            throw ValidationException::withMessages(['image' => 'The image is too large ('.number_format($width).' by '.number_format($height).' pixels).']);
        }
        // Decoding takes about 5 bytes a pixel; an upload past 5,000 pixels a side would outgrow the web server's
        // memory.
        if ($strict && ($width > self::MAX_UPLOAD_SIDE || $height > self::MAX_UPLOAD_SIDE)) {
            throw ValidationException::withMessages(['image' => 'The image can be at most '.number_format(self::MAX_UPLOAD_SIDE).' pixels on a side. Shrink it first.']);
        }
        if ($strict && $entry->u_height > 0) {
            $expected = self::WIDTH_PER_UNIT_HEIGHT / $entry->u_height;
            $ratio = $width / $height;
            if ($ratio < $expected / 2 || $ratio > $expected * 2) {
                throw ValidationException::withMessages(['image' => 'That is not the shape of a '.rtrim(rtrim((string) $entry->u_height, '0'), '.').'U rack face. Crop the photo to the faceplate.']);
            }
        }

        $image = @imagecreatefromstring($bytes) ?: throw ValidationException::withMessages(['image' => 'The image could not be read.']);
        if ($width > self::MAX_WIDTH) {
            $scaled = imagescale($image, self::MAX_WIDTH, max(1, (int) round($height * self::MAX_WIDTH / $width)));
            imagedestroy($image);
            $image = $scaled;
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);   // WebP takes full color only; many library PNGs use a palette
        }
        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, 82);
        $webp = (string) ob_get_clean();
        [$w, $h] = [imagesx($image), imagesy($image)];
        imagedestroy($image);

        return DB::transaction(function () use ($entry, $face, $source, $company, $sha, $webp, $w, $h) {
            $row = new DeviceModelImage;
            $row->forceFill(['device_model_id' => $entry->id, 'face' => $face, 'path' => '', 'width' => $w, 'height' => $h, 'source' => $source,
                'source_sha' => $sha, 'added_by_company_id' => $company?->id])->save();
            $path = 'catalog/'.$entry->public_id.'/'.$row->public_id.'.webp';
            Storage::disk(self::DISK)->put($path, $webp);
            $row->forceFill(['path' => $path])->save();

            return $row;
        });
    }
}

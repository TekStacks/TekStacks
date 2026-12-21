<?php

namespace App\Http\Controllers;

use App\Catalog\RackImages;
use App\Models\DeviceModelImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * A device library rack face image, for anyone signed in to a company: shown ones in racks, and uploads still waiting
 * so companies can verify them. Served from the platform's storage, never linked to it directly.
 */
class DeviceImageController
{
    public function __invoke(DeviceModelImage $image): Response
    {
        $disk = Storage::disk(RackImages::DISK);
        abort_unless($disk->exists($image->path), 404);

        return response($disk->get($image->path), 200, [
            'Content-Type' => 'image/webp',
            // A stored faceplate is never overwritten (a replacement is a new image at a new address), so browsers keep it a year.
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}

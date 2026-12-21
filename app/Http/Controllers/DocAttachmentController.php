<?php

namespace App\Http\Controllers;

use App\Models\DocAttachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a documentation attachment to someone who may read documentation in its company. The
 * route sits behind feature:documentation and docs.view; the organization scope keeps another
 * client's file out of reach. Images open inline, anything else downloads.
 */
class DocAttachmentController
{
    public function __invoke(DocAttachment $attachment): StreamedResponse
    {
        $disposition = $attachment->isImage() ? 'inline' : 'attachment';

        return Storage::disk('attachments')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, max-age=3600',
        ], $disposition);
    }
}

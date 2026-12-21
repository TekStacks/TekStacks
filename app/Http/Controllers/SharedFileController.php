<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Features\Feature;
use App\Files\Languages;
use App\Files\ShareLinks;
use App\Models\FileShare;
use App\Models\FileShareOpen;
use App\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A file opened through its public link, without signing in. Only on the owning company's host
 * (the tenant scope finds no other company's link), only while the link is live and the company's
 * plan has files. An upload downloads; a snippet opens a read only page like a GitHub gist.
 */
class SharedFileController
{
    public function show(Request $request, string $token, ShareLinks $links): Response
    {
        $share = $this->share($token, $links);

        if (! $share->file->isSnippet()) {
            return $this->download($request, $token, $links);
        }

        $this->used($request, $share, 'viewed');

        return response()->view('files.shared', [
            'file' => $share->file,
            'token' => $token,
            'parts' => array_map(fn ($p) => [...$p, 'language' => Languages::valid($p['language'] ?? null)], $share->file->currentVersion->parts ?? []),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function download(Request $request, string $token, ShareLinks $links): Response
    {
        $share = $this->share($token, $links);
        $this->used($request, $share, 'downloaded');

        $response = FileDownloadController::send($share->file, $share->file->currentVersion);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** One part of a snippet as plain text, for curl and "Raw". */
    public function raw(Request $request, string $token, int $part, ShareLinks $links): Response
    {
        $share = $this->share($token, $links);
        abort_unless($share->file->isSnippet(), 404);
        $content = $share->file->currentVersion->parts[$part]['content'] ?? abort(404);
        $this->used($request, $share, 'raw');

        return response($content, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    private function share(string $token, ShareLinks $links): FileShare
    {
        abort_unless(app(Tenancy::class)->tenant()->hasFeature(Feature::Files), 404);

        return $links->find($token) ?? abort(404, 'This link has expired or was turned off.');
    }

    /** Counts the open and records it: when, the IP, the browser and how. The open itself is in the activity log. */
    private function used(Request $request, FileShare $share, string $how): void
    {
        $share->forceFill(['downloads' => $share->downloads + 1, 'last_used_at' => now()])->saveQuietly();

        $open = new FileShareOpen;
        $open->forceFill([
            'tenant_id' => $share->tenant_id,
            'file_share_id' => $share->getKey(),
            'how' => $how,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
        ])->save();

        Audit::record('file', 'share_opened', $share->file, [
            'file' => $share->file->name,
            'how' => ['viewed' => 'viewed', 'downloaded' => 'downloaded', 'raw' => 'raw text'][$how] ?? $how,
            'ip' => $open->ip,
            'browser' => $open->browser(),
        ]);
    }
}

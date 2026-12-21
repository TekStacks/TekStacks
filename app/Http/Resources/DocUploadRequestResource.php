<?php

namespace App\Http\Resources;

use App\Docs\ImagePlaceholders;
use App\Models\DocPage;
use App\Models\DocUploadRequest;
use Illuminate\Http\Request;

/**
 * An upload request, for /v1/docs/upload-requests: whether the person has used it, the pages it fills with how many
 * placeholders each holds now, and once done what the upload filled. Never the link or who asked: the link is answered
 * once, on creation.
 *
 * @property DocUploadRequest $resource
 */
class DocUploadRequestResource extends PublicResource
{
    public const OBJECT = 'doc_upload_request';

    public const WITH = ['pages'];

    protected function fields(Request $request): array
    {
        $pages = collect($this->related('pages'))->map(fn (DocPage $page) => [
            'id' => $page->public_id,
            'title' => $page->title,
            'placeholders' => ImagePlaceholders::count($page->body),
        ])->values()->all();

        return [
            'status' => $this->resource->status(),
            'expires_at' => $this->time($this->resource->expires_at),
            'completed_at' => $this->time($this->resource->completed_at),
            'pages' => $pages,
            'placeholders' => array_sum(array_column($pages, 'placeholders')),
            'result' => $this->result(),
        ];
    }

    /**
     * Once done, what the upload filled: the placeholders resolved (with the attachment each now shows), those left
     * unresolved and why (past_end, unsupported, too_large), and the images no placeholder named, each with the
     * document's text around it. Public ids only. Null while waiting or expired.
     *
     * @return array{document: string, images: int, resolved: list<array<string, mixed>>, unresolved: list<array<string, mixed>>, unreferenced: list<array<string, mixed>>}|null
     */
    private function result(): ?array
    {
        $result = $this->resource->result;
        if ($this->resource->status() !== 'done' || ! is_array($result)) {
            return null;
        }

        return [
            'document' => (string) ($result['document'] ?? ''),
            'images' => (int) ($result['images'] ?? 0),
            'resolved' => array_values($result['resolved'] ?? []),
            'unresolved' => array_values($result['unresolved'] ?? []),
            'unreferenced' => array_values($result['unreferenced'] ?? []),
        ];
    }
}

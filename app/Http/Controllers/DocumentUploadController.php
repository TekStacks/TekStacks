<?php

namespace App\Http\Controllers;

use App\Docs\FillDocumentImages;
use App\Files\ChunkedUploads;
use App\Models\DocUploadRequest;
use App\Tenancy\OrganizationScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The three steps of uploading an upload link's Word document in pieces: start, each piece, finish.
 * Keyed by the request's public id, so the link's token is never sent again, and
 * only for the person the link was made for; anyone else's request is not found. Finishing fills the pages through
 * FillDocumentImages, and the document is deleted whatever happens.
 */
class DocumentUploadController
{
    public function start(Request $request, string $upload, ChunkedUploads $uploads): JsonResponse
    {
        $found = $this->find($upload);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']]);

        return response()->json(['token' => $uploads->startDocument($request->user(), $data['name'], (int) $data['size'], $found), 'chunk' => ChunkedUploads::CHUNK_BYTES]);
    }

    public function chunk(Request $request, string $upload, string $token, int $index, ChunkedUploads $uploads): JsonResponse
    {
        $found = $this->find($upload);

        return response()->json(['received' => $uploads->append($request->user(), $token, $index, (string) $request->getContent(), ChunkedUploads::documentPurpose($found))]);
    }

    public function finish(Request $request, string $upload, string $token, ChunkedUploads $uploads, FillDocumentImages $fill): JsonResponse
    {
        $found = $this->find($upload);

        try {
            $fill($request->user(), $request->user(), $found, $uploads->finish($request->user(), $token, ChunkedUploads::documentPurpose($found)));
        } finally {
            $uploads->forget($token);
        }

        // No page to go to: the link page shows what was filled.
        return response()->json(['url' => null]);
    }

    private function find(string $upload): DocUploadRequest
    {
        return DocUploadRequest::withoutGlobalScope(OrganizationScope::class)
            ->where('public_id', $upload)->where('user_id', auth()->id())->firstOrFail();
    }
}

<?php

namespace App\Http\Controllers;

use App\Files\ChunkedUploads;
use App\Files\SaveFile;
use App\Models\File;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The three steps of an upload sent in pieces: start, each piece, finish. */
class ChunkedUploadController
{
    public function start(Request $request, ChunkedUploads $uploads): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']]);

        return response()->json(['token' => $uploads->start($request->user(), $data['name'], (int) $data['size']), 'chunk' => ChunkedUploads::CHUNK_BYTES]);
    }

    public function chunk(Request $request, string $token, int $index, ChunkedUploads $uploads): JsonResponse
    {
        return response()->json(['received' => $uploads->append($request->user(), $token, $index, (string) $request->getContent())]);
    }

    public function finish(Request $request, string $token, ChunkedUploads $uploads, SaveFile $save): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:255'], 'file' => ['nullable', 'string'],
        ]);
        $existing = filled($data['file'] ?? null) ? File::where('public_id', $data['file'])->firstOrFail() : null;

        try {
            $file = $save->upload($request->user(), $existing, $uploads->finish($request->user(), $token), $request->user(), $data['name'] ?? null, $data['description'] ?? null, $data['note'] ?? null);
        } finally {
            $uploads->forget($token);
        }

        return response()->json(['url' => route('files.show', $file), 'name' => $file->name]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Features\Feature;
use App\Files\ChunkedUploads;
use App\Files\RecordFiles;
use App\Files\SaveFile;
use App\Models\Circuit;
use App\Models\File;
use App\Tenancy\Tenancy;
use Filament\Notifications\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The three steps of an upload sent in pieces: start, each piece, finish, which also attaches a new file to the circuit it names. */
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

    public function finish(Request $request, string $token, ChunkedUploads $uploads, SaveFile $save, RecordFiles $files): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:255'], 'file' => ['nullable', 'string'],
            'circuit' => ['nullable', 'string', 'prohibits:file'],
        ]);
        $existing = filled($data['file'] ?? null) ? File::where('public_id', $data['file'])->firstOrFail() : null;
        $circuit = filled($data['circuit'] ?? null) ? self::circuit($request, $data['circuit']) : null;

        try {
            $file = $save->upload($request->user(), $existing, $uploads->finish($request->user(), $token), $request->user(), $data['name'] ?? null, $data['description'] ?? null, $data['note'] ?? null);
        } finally {
            $uploads->forget($token);
        }

        if ($circuit !== null) {
            $files->attach($request->user(), $circuit, $file);
            Notification::make()->title('File added')->success()->send();
        }

        return response()->json(['url' => $circuit === null ? route('files.show', $file) : route('network.circuits.show', $circuit), 'name' => $file->name]);
    }

    /** The circuit by its public id, for someone who can see circuits. */
    private static function circuit(Request $request, string $publicId): Circuit
    {
        abort_unless(app(Tenancy::class)->tenant()->hasFeature(Feature::Network) && $request->user()->can('network.view'), 403);

        return Circuit::where('public_id', $publicId)->firstOrFail();
    }
}

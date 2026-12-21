<?php

namespace App\Files;

use App\Auth\Actor;
use App\Docs\DocxImages;
use App\Docs\FillDocumentImages;
use App\Models\DocUploadRequest;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Uploads sent in pieces, so a big installer never meets the server's PHP upload limit. Each piece is stored as its own
 * object on the `chunks` disk (the S3 bucket when FILES_DISK=s3), so pieces arriving at different servers still meet;
 * the server that finishes joins them in order into a local temporary file, which goes through SaveFile like any
 * upload, with the same quota and largest file checks. Progress lives in the shared cache. Unfinished uploads are
 * removed after a day. An upload belongs to the user or API token that started it; nobody else can add to it or finish
 * it. Each upload has a purpose, a file for Files or the document of one upload link, and finishes only as what it was
 * started for. A link holds one document upload at a time: starting another replaces it.
 */
final class ChunkedUploads
{
    public const CHUNK_BYTES = 5 * 1024 * 1024;

    public const FILE = 'file';

    /** Where a document fill copies images out of the document, on the `local` disk, one folder per fill. */
    public const EXTRACTED = 'extracted';

    private const TTL = 86400;

    public function __construct(private readonly StorageQuota $quota, private readonly FileStorage $storage) {}

    /** Checks the whole file would be accepted before any of it is sent. */
    public function start(Actor $user, string $name, int $size): string
    {
        $tenant = app(Tenancy::class)->tenant();
        $this->quota->assertUploadAllowed($tenant, $this->storage->target($tenant));
        $this->quota->assertFits($tenant, $size, 'file', onPlatform: $this->storage->target($tenant) === FileStorage::PLATFORM);

        return $this->begin($user, $name, $size, self::FILE);
    }

    /**
     * Starts the upload of the Word document whose images fill an upload link's pages. No quota check: the document
     * is never kept, and the images it holds are checked when the fill stores them.
     */
    public function startDocument(Actor $user, string $name, int $size, DocUploadRequest $request): string
    {
        if ($size > FillDocumentImages::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Upload a document up to '.(FillDocumentImages::MAX_BYTES / 1024 / 1024).' MB.']);
        }
        if (! str_ends_with(mb_strtolower($name), '.docx')) {
            throw ValidationException::withMessages(['file' => DocxImages::REFUSED]);
        }
        if ($request->status() !== 'waiting') {
            throw ValidationException::withMessages(['file' => $request->status() === 'done' ? FillDocumentImages::USED : FillDocumentImages::EXPIRED]);
        }

        // One upload in flight per link: starting again forgets the last one and deletes its pieces.
        $purpose = self::documentPurpose($request);
        $previous = Cache::get(self::latestKey($purpose));
        if (is_string($previous)) {
            $this->discard($previous);
        }
        $token = $this->begin($user, $name, $size, $purpose);
        Cache::put(self::latestKey($purpose), hash('sha256', $token), self::TTL);

        return $token;
    }

    /** What an upload link's document upload is for, so it can never be finished as anything else. */
    public static function documentPurpose(DocUploadRequest $request): string
    {
        return 'doc-upload:'.$request->public_id;
    }

    private function begin(Actor $user, string $name, int $size, string $purpose): string
    {
        $token = Str::random(40);
        Cache::put(self::key($token), ['owner' => self::owner($user), 'tenant' => app(Tenancy::class)->tenant()->getKey(), 'purpose' => $purpose, 'name' => mb_substr($name, 0, 255), 'size' => $size, 'received' => 0, 'chunks' => 0], self::TTL);

        return $token;
    }

    /** Appends piece $index; pieces must arrive in order. Returns the bytes received so far. */
    public function append(Actor $user, string $token, int $index, string $bytes, string $purpose = self::FILE): int
    {
        $upload = $this->upload($user, $token, $purpose);
        if ($index !== $upload['chunks']) {
            throw ValidationException::withMessages(['file' => 'A piece arrived out of order. Start the upload again.']);
        }
        if (strlen($bytes) > self::CHUNK_BYTES || $upload['size'] < $upload['received'] + strlen($bytes)) {
            throw ValidationException::withMessages(['file' => 'That piece is larger than expected.']);
        }

        Storage::disk('chunks')->put(self::dir($token).'/'.sprintf('%05d', $index), $bytes);
        $upload['received'] += strlen($bytes);
        $upload['chunks']++;
        Cache::put(self::key($token), $upload, self::TTL);

        return $upload['received'];
    }

    /**
     * The finished file, joined from its pieces into a temporary file on this server, ready for SaveFile (or, for a
     * document, FillDocumentImages). Refused when the upload was started for another purpose.
     */
    public function finish(Actor $user, string $token, string $purpose = self::FILE): UploadedFile
    {
        $upload = $this->upload($user, $token, $purpose);
        if ($upload['received'] !== $upload['size']) {
            throw ValidationException::withMessages(['file' => 'The upload is incomplete. Start it again.']);
        }

        $chunks = Storage::disk('chunks');
        $local = Storage::disk('local');
        $local->makeDirectory('assembled');
        $path = $local->path(self::assembled($token));
        $out = fopen($path, 'wb');
        for ($index = 0; $index < $upload['chunks']; $index++) {
            $piece = $chunks->readStream(self::dir($token).'/'.sprintf('%05d', $index));
            if ($piece === null || $piece === false) {
                fclose($out);
                throw ValidationException::withMessages(['file' => 'A piece of the upload is missing. Start it again.']);
            }
            stream_copy_to_stream($piece, $out);
            fclose($piece);
        }
        fclose($out);

        if (filesize($path) !== $upload['size']) {
            throw ValidationException::withMessages(['file' => 'The upload is incomplete. Start it again.']);
        }

        return new UploadedFile($path, $upload['name'], null, null, true);
    }

    public function forget(string $token): void
    {
        $this->discard(hash('sha256', $token));
    }

    /** Forgets an upload and deletes its pieces and joined file, by its token's hash. */
    private function discard(string $hash): void
    {
        Cache::forget('upload:'.$hash);
        Storage::disk('chunks')->deleteDirectory($hash);
        Storage::disk('local')->delete('assembled/'.$hash);
    }

    /** Removes pieces of uploads nobody finished, and joined files left behind on this server. */
    public static function prune(): int
    {
        $dayAgo = now()->subDay()->getTimestamp();
        $chunks = Storage::disk('chunks');
        $stale = collect($chunks->directories())->filter(fn (string $dir) => collect($chunks->files($dir))
            ->every(fn (string $file) => $chunks->lastModified($file) < $dayAgo));
        $stale->each(fn (string $dir) => $chunks->deleteDirectory($dir));

        $local = Storage::disk('local');
        collect($local->files('assembled'))->filter(fn (string $file) => $local->lastModified($file) < $dayAgo)->each(fn (string $file) => $local->delete($file));
        // Images a document fill copied out and could not delete (the server stopped part way).
        collect($local->directories(self::EXTRACTED))->filter(fn (string $dir) => collect($local->files($dir))->every(fn (string $file) => $local->lastModified($file) < $dayAgo))
            ->each(fn (string $dir) => $local->deleteDirectory($dir));

        return $stale->count();
    }

    /**
     * @return array{owner: string, tenant: int, purpose: string, name: string, size: int, received: int, chunks: int}
     */
    private function upload(Actor $user, string $token, string $purpose): array
    {
        $upload = strlen($token) === 40 ? Cache::get(self::key($token)) : null;
        if (! is_array($upload) || ($upload['owner'] ?? null) !== self::owner($user) || $upload['tenant'] !== app(Tenancy::class)->tenant()->getKey()) {
            throw ValidationException::withMessages(['file' => 'That upload has expired. Start it again.']);
        }
        if (($upload['purpose'] ?? self::FILE) !== $purpose) {
            throw ValidationException::withMessages(['file' => 'That upload was started for something else. Start it again.']);
        }

        return $upload;
    }

    /** Who an upload belongs to: a user or an API token, never confused for one another. */
    private static function owner(Actor $actor): string
    {
        return ($actor instanceof User ? 'user:' : 'token:').$actor->getKey();
    }

    private static function key(string $token): string
    {
        return 'upload:'.hash('sha256', $token);
    }

    /** The hash of the latest upload started for a purpose, so starting another replaces it. */
    private static function latestKey(string $purpose): string
    {
        return 'upload-latest:'.$purpose;
    }

    private static function dir(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function assembled(string $token): string
    {
        return 'assembled/'.hash('sha256', $token);
    }
}

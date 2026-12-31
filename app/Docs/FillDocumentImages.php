<?php

namespace App\Docs;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Files\ChunkedUploads;
use App\Files\FileName;
use App\Files\StorageQuota;
use App\Models\DocAttachment;
use App\Models\DocPage;
use App\Models\DocUploadRequest;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The one way an upload link's document fills its pages: the Word document's body images are numbered (DocxImages),
 * each `![text](image:N)` placeholder in the pages' current bodies gets image N stored as an attachment of its page,
 * and each changed page is saved once through SavePage with the placeholders pointing at their attachments. Needs what
 * writing a page needs (docs.manage and the plan's Documentation), runs as the person the link was made for, and closes
 * the link only when it succeeds.
 *
 * The request and its pages are rechecked here, since the link passed through a chat and an hour may have gone by: the
 * request is the person's and in the current company (TenantScope stays on; only OrganizationScope is lifted, by name),
 * its client still belongs to the company, and every page is still in that client. Access is not restricted per person
 * within a client, so reaching the client is enough.
 *
 * All or nothing: the images' total is checked against the storage quota before anything is written, the rows are
 * written in one transaction, and on any failure the files this fill wrote are deleted. The images copied out of the
 * document are always deleted; the document itself is the caller's to delete (ChunkedUploads::forget).
 */
class FillDocumentImages
{
    public const MAX_BYTES = 50 * 1024 * 1024;

    public const USED = 'This link was already used. Ask your AI assistant for a new one.';

    public const EXPIRED = 'This link expired. Ask your AI assistant for a new one.';

    /** The image types an attachment takes, with the extension a stored image is named with. */
    private const EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function __construct(private readonly Attachments $attachments, private readonly SavePage $save, private readonly StorageQuota $quota) {}

    public function __invoke(?Actor $actor, User $person, DocUploadRequest $request, UploadedFile $document): DocUploadRequest
    {
        SavePage::authorize($actor);
        $name = FileName::clean($document->getClientOriginalName(), 'document.docx');

        /** @var list<string> $written */
        $written = [];
        $docx = null;
        try {
            return DB::transaction(function () use ($actor, $person, $request, $document, $name, &$written, &$docx) {
                $request = $this->lock($request, $person);
                $pages = $this->pages($request);

                $docx = DocxImages::open((string) $document->getRealPath(), Storage::disk('local')->path(ChunkedUploads::EXTRACTED.'/'.Str::random(32)));
                $plan = $this->plan($docx, $pages);
                $this->quota->assertRoomFor(app(Tenancy::class)->tenant(), $plan['bytes'], 'file');

                $slug = Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'document';
                $stored = [];
                // The link names its own client, so it fills that client's pages whichever one the person is working in.
                app(Tenancy::class)->inOrganization($request->organization, function () use ($actor, $person, $pages, $plan, $slug, $name, &$written, &$stored) {
                    foreach ($pages as $page) {
                        $urls = [];
                        foreach ($plan['store'][$page->getKey()] ?? [] as $n => $image) {
                            $file = new UploadedFile($image['path'], "{$slug}-{$n}.".self::EXTENSIONS[$image['mime']], $image['mime'], null, true);
                            $attachment = $this->attachments->store($actor, $page, $file, $person);
                            $written[] = $attachment->path;
                            $stored[$page->getKey()][$n] = $attachment->public_id;
                            $urls[$n] = '/docs/files/'.$attachment->public_id;
                        }
                        $body = ImagePlaceholders::replace($page->body, $urls);
                        if ($urls !== [] && $body !== $page->body) {
                            ($this->save)($actor, $page, $page->title, $body, $this->parentOf($page), $person, note: 'Images from '.$name);
                        }
                    }
                });

                $resolved = array_map(fn (array $entry) => [
                    'n' => $entry['n'], 'page' => $entry['page'], 'text' => $entry['text'],
                    'attachment' => $stored[$entry['page_key']][$entry['n']], 'context' => $entry['context'],
                ], $plan['resolved']);

                $request->forceFill(['completed_at' => now(), 'result' => [
                    'document' => $name,
                    'images' => $plan['images'],
                    'max_mb' => $plan['max_mb'],
                    'resolved' => $resolved,
                    'unresolved' => $plan['unresolved'],
                    'unreferenced' => $plan['unreferenced'],
                ]])->save();
                Audit::record('doc_upload_request', 'imported', $request, [
                    'document' => $name, 'resolved' => count($resolved), 'unresolved' => count($plan['unresolved']),
                    'unreferenced' => count($plan['unreferenced']), 'attachments' => count($written),
                ]);

                return $request;
            });
        } catch (Throwable $e) {
            if ($written !== []) {
                Storage::disk('attachments')->delete($written);
            }
            throw $e;
        } finally {
            $docx?->close();
        }
    }

    /** The request, locked so two uploads at once cannot both fill it, when it is still the person's to use. */
    private function lock(DocUploadRequest $request, User $person): DocUploadRequest
    {
        $locked = DocUploadRequest::withoutGlobalScope(OrganizationScope::class)->whereKey($request->getKey())->lockForUpdate()->first();
        abort_if($locked === null || (int) $locked->user_id !== (int) $person->getKey(), 404);

        return match ($locked->status()) {
            'done' => throw self::refuse(self::USED),
            'expired' => throw self::refuse(self::EXPIRED),
            default => $locked,
        };
    }

    /** @return Collection<int, DocPage> the request's pages, each still in its client, which is still the company's */
    private function pages(DocUploadRequest $request): Collection
    {
        if (! Organization::query()->whereKey($request->organization_id)->exists()) {
            throw self::refuse('The client these pages are in is no longer in your company. Ask your AI assistant for a new link.');
        }

        $pages = $request->pages()->get();
        foreach ($pages as $page) {
            if ((int) $page->organization_id !== (int) $request->organization_id) {
                throw self::refuse("Page \"{$page->title}\" moved to another client. Ask your AI assistant for a new link.");
            }
        }

        return $pages;
    }

    /**
     * What the fill will do: each placeholder resolved or not and why, the images to store per (page, N), their total
     * bytes, the images no page names, and the largest image it takes in MB: the smaller of the attachment limit and
     * the plan's largest file, so one image over it is left out rather than failing the fill.
     *
     * @param  Collection<int, DocPage>  $pages
     * @return array{images: int, max_mb: int, bytes: int, store: array<int, array<int, array{path: string, mime: string, size: int}>>, resolved: list<array<string, mixed>>, unresolved: list<array<string, mixed>>, unreferenced: list<array{n: int, context: string}>}
     */
    private function plan(DocxImages $docx, Collection $pages): array
    {
        $images = collect($docx->images())->keyBy('n');
        $largestKb = $this->quota->largestFileKb(app(Tenancy::class)->tenant());
        $maxMb = min(intdiv(DocAttachment::MAX_KB, 1024), $largestKb === null ? PHP_INT_MAX : intdiv($largestKb, 1024));
        $maxBytes = $maxMb * 1024 ** 2;
        $this->assertFitsExtraction($docx, $images, $pages, $maxBytes);
        $outcomes = [];
        $store = [];
        $resolved = [];
        $unresolved = [];
        $named = [];

        foreach ($pages as $page) {
            foreach (ImagePlaceholders::in($page->body) as $placeholder) {
                $n = $placeholder['n'];
                $named[$n] = true;
                $image = $images->get($n);
                // Each part is copied out once, however many numbers name it (a reused picture).
                $outcome = $image === null ? 'past_end' : ($outcomes[$image['part'] ?? "linked:{$n}"] ??= $this->outcome($docx, $image, $maxBytes));
                $entry = ['n' => $n, 'page' => $page->public_id, 'text' => $placeholder['text']];

                if (is_array($outcome)) {
                    $store[$page->getKey()][$n] = $outcome;
                    $resolved[] = [...$entry, 'page_key' => $page->getKey(), 'context' => $image['context']];
                } else {
                    $unresolved[] = [...$entry, 'reason' => $outcome, 'context' => $image['context'] ?? null];
                }
            }
        }

        $bytes = 0;
        foreach ($store as $byNumber) {
            $bytes += array_sum(array_column($byNumber, 'size'));
        }

        return [
            'images' => $images->count(),
            'max_mb' => $maxMb,
            'bytes' => $bytes,
            'store' => $store,
            'resolved' => $resolved,
            'unresolved' => $unresolved,
            'unreferenced' => $images->reject(fn (array $image) => isset($named[$image['n']]))
                ->map(fn (array $image) => ['n' => $image['n'], 'context' => $image['context']])->values()->all(),
        ];
    }

    /**
     * The image copied out and ready to store, or why it cannot be: `unsupported` for a linked picture or a type an
     * attachment refuses (EMF, WMF, TIFF, SVG), `too_large` past $maxBytes.
     *
     * @param  array{n: int, part: ?string, context: string}  $image
     * @return array{path: string, mime: string, size: int}|string
     */
    private function outcome(DocxImages $docx, array $image, int $maxBytes): array|string
    {
        if ($image['part'] === null) {
            return 'unsupported';
        }
        $extracted = $docx->extract($image['part'], $maxBytes);
        if ($extracted === null) {
            return 'too_large';
        }

        if (! isset(self::EXTENSIONS[$extracted['mime']]) || ! in_array($extracted['mime'], DocAttachment::TYPES, true)) {
            $docx->discard($extracted['path']);

            return 'unsupported';
        }

        return $extracted;
    }

    /**
     * Refuses, before anything is copied out, a document whose named images declare more bytes together than one
     * document may have extracted (DocxImages::MAX_EXTRACTED_BYTES). Each part counts once, and a part over $maxBytes
     * is not extracted at all. Declared sizes can lie, so DocxImages also counts the bytes it reads.
     * Not checked against the storage quota here: the declared total includes formats that are never stored, and
     * the quota is checked on what will be stored before anything is written.
     *
     * @param  Collection<int, array{n: int, part: ?string, context: string}>  $images
     * @param  Collection<int, DocPage>  $pages
     */
    private function assertFitsExtraction(DocxImages $docx, Collection $images, Collection $pages, int $maxBytes): void
    {
        $parts = [];
        foreach ($pages as $page) {
            foreach (ImagePlaceholders::in($page->body) as $placeholder) {
                $part = $images->get($placeholder['n'])['part'] ?? null;
                if ($part !== null) {
                    $parts[$part] = true;
                }
            }
        }

        $declared = 0;
        foreach (array_keys($parts) as $part) {
            $size = $docx->declaredSize($part);
            $declared += $size > $maxBytes ? 0 : $size;
        }
        if ($docx->wouldPassCap($declared)) {
            throw self::refuse(DocxImages::TOO_LARGE_TOGETHER);
        }
    }

    /** The page's parent whichever client is being worked in, so the save keeps it. */
    private function parentOf(DocPage $page): ?DocPage
    {
        return $page->parent_id === null ? null : DocPage::withoutGlobalScope(OrganizationScope::class)->find($page->parent_id);
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}

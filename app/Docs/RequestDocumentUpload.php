<?php

namespace App\Docs;

use App\Auth\Actor;
use App\Models\DocPage;
use App\Models\DocUploadRequest;
use App\Models\User;
use App\Support\LinkToken;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The one way an upload link is asked for: a person's AI assistant has written pages with `![text](image:N)`
 * placeholders and wants a link the person opens, signed in, to upload the document whose images fill them. Needs what
 * writing a page needs (docs.manage and the plan's Documentation), in the client the pages belong to. A refusal of the
 * pages named is on `pages`, in words an assistant can act on. The link is returned once, here, and never again: the row keeps only the hash of its secret.
 */
class RequestDocumentUpload
{
    public const MAX_PAGES = 20;

    /**
     * @param  list<mixed>  $pages  the pages' public ids, in the order the fill should read them
     * @return array{request: DocUploadRequest, url: string}
     */
    public function __invoke(?Actor $actor, User $person, array $pages): array
    {
        SavePage::authorize($actor);
        $found = $this->pages($pages);
        SavePage::authorize($actor, ...$found);

        $secret = Str::random(40);

        $request = DB::transaction(function () use ($person, $found, $secret) {
            // One at a time per person, so two requests at once cannot both be the tenth.
            User::query()->whereKey($person->getKey())->lockForUpdate()->first();
            $open = DocUploadRequest::withoutGlobalScope(OrganizationScope::class)->where('user_id', $person->getKey())->open()->count();
            if ($open >= DocUploadRequest::MAX_OPEN) {
                throw self::refuse('You already have '.DocUploadRequest::MAX_OPEN.' open upload links. Wait for one to be used or to expire (each lasts an hour).');
            }

            $request = new DocUploadRequest;
            $request->forceFill([
                'organization_id' => $found[0]->organization_id,
                'user_id' => $person->getKey(),
                'secret_hash' => DocUploadRequest::hashSecret($secret),
                'expires_at' => now()->addMinutes(DocUploadRequest::LIFETIME_MINUTES),
            ])->save();
            $request->pages()->attach(collect($found)->values()->mapWithKeys(fn (DocPage $page, int $i) => [$page->getKey() => ['position' => $i]])->all());

            return $request;
        });

        $token = LinkToken::for(LinkToken::DOC_UPLOAD, $person, $request->expires_at, $secret);

        return ['request' => $request, 'url' => app(Tenancy::class)->tenant()->route('docs.upload', ['token' => $token])];
    }

    /**
     * The named pages, in order, each reachable, current and holding a placeholder, all in one client.
     *
     * @param  list<mixed>  $ids
     * @return list<DocPage>
     */
    private function pages(array $ids): array
    {
        if (! array_is_list($ids) || $ids === [] || count($ids) > self::MAX_PAGES || array_filter($ids, fn ($id) => ! is_string($id) || $id === '') !== []) {
            throw self::refuse('Name 1 to '.self::MAX_PAGES.' pages by their ids (doc_...).');
        }
        foreach (array_count_values($ids) as $id => $times) {
            if ($times > 1) {
                throw self::refuse("Page {$id} is named twice.");
            }
        }

        // Through the scoped query, so another company's page, or a client's the person is not working in, is not
        // found.
        $pages = DocPage::query()->whereIn('public_id', $ids)->get()->keyBy('public_id');
        $found = [];
        foreach ($ids as $id) {
            $page = $pages[$id] ?? throw self::refuse("Page {$id} was not found. Use search_documentation to find the page's id.");
            if ($page->archived_at !== null) {
                throw self::refuse("Page \"{$page->title}\" is archived. Unarchive it first, or name another page.");
            }
            if (ImagePlaceholders::count($page->body) === 0) {
                throw self::refuse("Page \"{$page->title}\" has no image placeholder. Mark each image in its text as ![what it shows](image:N), then request the link again.");
            }
            $found[] = $page;
        }

        if (collect($found)->pluck('organization_id')->unique()->count() > 1) {
            throw self::refuse('These pages are in different clients. Request one link per client.');
        }

        return $found;
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['pages' => [$message]]);
    }
}

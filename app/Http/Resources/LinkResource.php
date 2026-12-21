<?php

namespace App\Http\Resources;

use App\Links\Links;
use App\Models\Link;
use Illuminate\Http\Request;

/**
 * One of the company's links, for /v1/links: its address, how to sign in and where the
 * password is, never a password: `password_kept_in_tekstacks` says it is kept encrypted in TekStacks (never which or
 * what), `password_reference` names any other place in words. And the records it belongs to. `client` is null for a
 * link shared with every client.
 *
 * @property Link $resource
 */
class LinkResource extends PublicResource
{
    public const OBJECT = 'link';

    public const WITH = ['organization', 'subjects.subject'];

    protected function fields(Request $request): array
    {
        $link = $this->resource;

        return [
            'client' => $link->organization_id === null ? null : $this->stub('organization'),
            'every_client' => $link->isShared(),
            'name' => $link->name,
            'url' => $link->url,
            'category' => $link->category,
            'sign_in' => $link->sign_in,
            'sign_in_note' => $link->sign_in_note,
            'username' => $link->username,
            'password_kept_in_tekstacks' => $link->passwordKeptHere(),
            'password_reference' => $link->password_reference,
            'notes' => $link->notes,
            'linked_to' => $link->subjects->filter(fn ($s) => $s->subject !== null)
                ->map(fn ($s) => ['kind' => Links::subjectKind($s->subject), ...self::stubFor($s->subject)])->values()->all(),
            'archived' => $link->isArchived(),
        ];
    }
}

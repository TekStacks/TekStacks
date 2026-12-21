<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\LinkResource;
use App\Links\Links;
use App\Models\Link;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The company's links: read by any token of the company, as everyone in it sees them, and
 * added, edited and archived with links.manage, through the class the Links page uses, the token as the actor. Never a
 * password, and never the Vault: where the password is comes in words (`password_reference`).
 *
 * @group Documentation
 *
 * @subgroup Links
 *
 * @subgroupDescription The company's important web addresses: how to sign in and where the password is, never the password. Read by any token; written with links.manage. On every plan.
 */
class LinkController extends ApiController
{
    private const FIELDS = ['name' => 'name', 'url' => 'url', 'category' => 'category', 'sign_in' => 'sign_in', 'sign_in_note' => 'sign_in_note',
        'username' => 'username', 'password_reference' => 'password_reference', 'notes' => 'notes', 'every_client' => 'every_client'];

    /** An id's prefix to the kind of record a link belongs to. */
    private const PREFIXES = ['ast' => 'equipment', 'loc' => 'location', 'ven' => 'vendor', 'svc' => 'service'];

    /**
     * List links
     *
     * Current ones by default: the client's and those shared with every client. Any token of the company.
     *
     * @queryParam search string Name, address, category or notes. No-example
     * @queryParam category string No-example
     * @queryParam archived string false (the default), true or all. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\LinkResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['search' => ['sometimes', 'string', 'max:100'], 'category' => ['sometimes', 'string', 'max:60'],
            'archived' => ['sometimes', Rule::in(['true', 'false', 'all'])]]);
        $query = Link::query()
            ->when($request->query('archived', 'false') === 'true', fn (Builder $q) => $q->whereNotNull('archived_at'))
            ->when($request->query('archived', 'false') === 'false', fn (Builder $q) => $q->whereNull('archived_at'))
            ->when($request->filled('category'), fn (Builder $q) => $q->where('category', $request->query('category')))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = ReferenceController::like($request->query('search'));
                $q->where(fn (Builder $m) => $m->where('name', 'like', $like)->orWhere('url', 'like', $like)->orWhere('category', 'like', $like)->orWhere('notes', 'like', $like));
            });

        return $this->list($request, $query, LinkResource::class);
    }

    /**
     * Get a link
     *
     * Any token of the company.
     *
     * @apiResource App\Http\Resources\LinkResource
     */
    public function show(Request $request, string $link): JsonResponse
    {
        return $this->one($request, $this->find(Link::class, $link), LinkResource::class);
    }

    /**
     * Add a link
     *
     * Needs `links.manage`. Never a password: say where it is in `password_reference`.
     *
     * @bodyParam name string required Example: Cloudflare dashboard
     * @bodyParam url string required http or https. Example: https://dash.cloudflare.com
     * @bodyParam category string Admin portals, Network, Vendors, Cloud, Monitoring, Other or the company's own. Example: Cloud
     * @bodyParam sign_in string sso, username or shared. Example: sso
     * @bodyParam sign_in_note string Such as which account to use. Example: Entra, blessed account
     * @bodyParam username string No-example
     * @bodyParam password_reference string Where the password is, in words. Example: LastPass: Network / Cloudflare
     * @bodyParam notes string Markdown. No-example
     * @bodyParam linked_to string[] The records it belongs to: equipment, location, vendor or service ids. No-example
     * @bodyParam every_client boolean For an MSP: shared with every client instead of one. No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\LinkResource
     */
    public function store(Request $request, Links $links): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::FIELDS), 'linked_to']);
        $link = $this->named(['secret_id' => 'password_reference'], fn () => $links->add($this->token($request), $this->data($body)));

        return $this->one($request, $link->fresh(), LinkResource::class, status: 201);
    }

    /**
     * Edit a link
     *
     * Only the fields sent change; `linked_to`, when sent, is the whole list. Needs `links.manage`.
     *
     * @bodyParam name string No-example
     * @bodyParam url string No-example
     * @bodyParam category string No-example
     * @bodyParam sign_in string No-example
     * @bodyParam sign_in_note string No-example
     * @bodyParam username string No-example
     * @bodyParam password_reference string No-example
     * @bodyParam notes string No-example
     * @bodyParam linked_to string[] No-example
     * @bodyParam every_client boolean No-example
     *
     * @apiResource App\Http\Resources\LinkResource
     */
    public function update(Request $request, string $link, Links $links): JsonResponse
    {
        $link = $this->find(Link::class, $link);
        $body = $this->body($request, [...array_keys(self::FIELDS), 'linked_to']);
        $this->named(['secret_id' => 'password_reference'], fn () => $links->save($this->token($request), $link, $this->data($body)));

        return $this->one($request, $link->fresh(), LinkResource::class);
    }

    /**
     * Archive a link
     *
     * It leaves the list and the records it belongs to; nothing is deleted. Needs `links.manage`.
     *
     * @apiResource App\Http\Resources\LinkResource
     */
    public function archive(Request $request, string $link, Links $links): JsonResponse
    {
        return $this->archived($request, $link, $links, true);
    }

    /**
     * Unarchive a link
     *
     * Needs `links.manage`.
     *
     * @apiResource App\Http\Resources\LinkResource
     */
    public function unarchive(Request $request, string $link, Links $links): JsonResponse
    {
        return $this->archived($request, $link, $links, false);
    }

    private function archived(Request $request, string $link, Links $links, bool $archived): JsonResponse
    {
        $link = $this->find(Link::class, $link);
        $this->body($request, []);
        $links->archive($this->token($request), $link, $archived);

        return $this->one($request, $link->fresh(), LinkResource::class);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function data(array $body): array
    {
        Validator::make($body, ['linked_to' => ['sometimes', 'array', 'max:50'], 'linked_to.*' => ['string'], 'every_client' => ['sometimes', 'boolean']])->validate();
        $data = $this->translate($body, self::FIELDS);
        if (array_key_exists('linked_to', $body)) {
            $data['subjects'] = collect($body['linked_to'])->map(function (string $id, int $i) {
                $kind = self::PREFIXES[explode('_', $id)[0]] ?? null;

                return $kind ? $this->resolve(Links::SUBJECTS[$kind], $id, "linked_to.{$i}")
                    : throw ValidationException::withMessages(["linked_to.{$i}" => ['A link belongs to equipment, a location, a vendor or a service.']]);
            })->all();
        }

        return $data;
    }
}

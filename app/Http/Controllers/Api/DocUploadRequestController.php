<?php

namespace App\Http\Controllers\Api;

use App\Docs\RequestDocumentUpload;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\DocUploadRequestResource;
use App\Models\DocUploadRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Upload requests: a person's AI assistant has written documentation pages with
 * image placeholders and asks for a link the person opens, signed in, to upload the document whose images fill them.
 * Through RequestDocumentUpload with the person as the actor. A company token has no person to sign in and upload, so
 * both routes refuse one, as approving a change is refused.
 *
 * @group Documentation
 *
 * @subgroup Upload requests
 *
 * @subgroupDescription A one hour link for a person to upload a document whose images fill the `![what it shows](image:N)` placeholders in documentation pages. Only for a person, through an AI assistant connected as them: a company token is refused.
 */
class DocUploadRequestController extends ApiController
{
    public const PERSON_ONLY = 'An upload link is for a person: ask from an AI assistant connected as you.';

    /**
     * Request an upload link
     *
     * For existing pages of one client, each holding at least one `![what it shows](image:N)` placeholder, where N is
     * the Nth image in the document's reading order. `meta.url` is the link: it lasts an hour, works for one upload,
     * needs the person signed in, and is answered only here, never again. Refused on `pages` for a page that is not
     * found, archived or has no placeholder, for pages in different clients, and when the person already has 10 open
     * links. Needs `docs.manage` and the plan's Documentation library. A company token is refused (403). A repeat with
     * the same `Idempotency-Key` returns the first answer for an hour, the link's life, not 24 hours.
     *
     * @bodyParam pages string[] required The pages' ids, in the order the document fills them, 1 to 20. Example: [":doc"]
     *
     * @response 201 {"data":{"id":"upr_Qm7Tz2KpWx","object":"doc_upload_request","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"status":"waiting","expires_at":"2026-10-19T15:03:00Z","completed_at":null,"pages":[{"id":"doc_Hk2Wq8RtLm","title":"Nutanix SSL certificate","placeholders":12}],"placeholders":12,"result":null,"created_at":"2026-10-19T14:03:00Z","updated_at":"2026-10-19T14:03:00Z"},"meta":{"url":"https://summit.tekstacks.com/docs/upload/eyJpdiI6..."}}
     */
    public function store(Request $request, RequestDocumentUpload $requestUpload): JsonResponse
    {
        $person = $this->person($request) ?? self::refuseToken();
        $body = $this->body($request, ['pages']);
        $pages = $body['pages'] ?? [];

        ['request' => $made, 'url' => $url] = $requestUpload($this->token($request), $person, is_array($pages) ? $pages : []);

        return (new DocUploadRequestResource(DocUploadRequestResource::load($made->fresh())))
            ->additional(['meta' => ['url' => $url]])->response()->setStatusCode(201);
    }

    /**
     * Get an upload request
     *
     * Whether the person has used the link: `waiting`, `done` or `expired`, and the pages with the placeholders each
     * holds now. Once `done`, `result` says what the upload filled: `resolved` placeholders with the attachment each
     * now shows, `unresolved` ones with a `reason` (`past_end`: N is past the document's last image, `unsupported`: a
     * format TekStacks cannot show or a linked picture, `too_large`: over the attachment limit or the plan's largest
     * file), and `unreferenced` images no placeholder named. Each carries `context`, the document's text around the
     * image (null past the end). `result` is null while waiting or expired. Only the person's own requests; anyone else's is not found. Never the link. Needs
     * `docs.manage` and the plan's Documentation library. A company token is refused (403).
     *
     * @response 200 {"data":{"id":"upr_Qm7Tz2KpWx","object":"doc_upload_request","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"status":"done","expires_at":"2026-10-19T15:03:00Z","completed_at":"2026-10-19T14:21:00Z","pages":[{"id":"doc_Hk2Wq8RtLm","title":"Nutanix SSL certificate","placeholders":1}],"placeholders":1,"result":{"document":"Nutanix SSL.docx","images":3,"resolved":[{"n":1,"page":"doc_Hk2Wq8RtLm","text":"Step 1: open Prism Central","attachment":"att_Rt5Wm2KqLp","context":"Sign in to Prism Central. [image] Open Settings, then SSL Certificate."}],"unresolved":[{"n":2,"page":"doc_Hk2Wq8RtLm","text":"Step 2: the certificate request","reason":"unsupported","context":"Open Settings, then SSL Certificate. [image] Generate the request."}],"unreferenced":[{"n":3,"context":"Generate the request. [image] Upload the signed certificate."}]},"created_at":"2026-10-19T14:03:00Z","updated_at":"2026-10-19T14:21:00Z"}}
     */
    public function show(Request $request, string $upload_request): JsonResponse
    {
        $person = $this->person($request) ?? self::refuseToken();

        return $this->one($request, $this->find(DocUploadRequest::query()->where('user_id', $person->getKey()), $upload_request), DocUploadRequestResource::class);
    }

    private static function refuseToken(): never
    {
        abort(AuthenticateApiToken::error(403, self::PERSON_ONLY));
    }
}

<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\HandOffs\PhoneHandOffs;
use App\Http\TrackingMiddleware;
use App\Models\PhoneHandOff;
use App\Tenancy\Tenancy;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Spatie\Activitylog\Facades\CauserResolver;
use Symfony\Component\HttpFoundation\Response;

/**
 * The phone's side of a hand off, at /h/{token} on the company's host. No sign in and
 * no session: the routes run without the session, CSRF and visit middleware, so the phone never holds a TekStacks
 * session or visitor cookie. The link and the cookie given to the first phone that opened it are the key; every post
 * also carries a header a form on another site cannot send. The page shows the task and the record's name, nothing else.
 */
class PhoneHandOffController
{
    /** The phone's claim, scoped to its own link's path. */
    public const COOKIE = 'tek_hand_off';

    /** Sent by the page's own scripts with every post; a cross site form cannot add it. */
    public const HEADER = 'X-Hand-Off';

    /** Left out of these routes, so nothing sets a session or a visitor cookie (TrackingMiddleware: a package's visits). */
    public const STATELESS = [StartSession::class, AuthenticateSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, TrackingMiddleware::GROUP];

    public function __construct(private readonly PhoneHandOffs $handOffs) {}

    public function show(Request $request, string $token): Response
    {
        $handOff = $this->handOffs->find($token);
        if ($handOff === null) {
            return $this->page('ended', status: 404);
        }

        return $this->asPerson($handOff, function () use ($request, $handOff, $token) {
            $claim = $this->handOffs->claim($handOff, $request->cookie(self::COOKIE), $request->userAgent());
            if ($claim === false) {
                return $this->page('in-use', status: 409);
            }

            $response = $this->page('open', $handOff, $token);
            if (is_string($claim)) {
                $response->headers->setCookie(cookie(self::COOKIE, $claim, PhoneHandOff::MINUTES + 1, '/h/'.$token, null, $request->isSecure(), true, false, 'lax'));
            }

            return $response;
        });
    }

    public function photo(Request $request, string $token): JsonResponse
    {
        $handOff = $this->held($request, $token);
        $request->validate(['photo' => ['required', 'file', 'max:25600', 'mimes:jpg,jpeg,png,webp,heic,heif']], [], ['photo' => 'photo']);

        return $this->asPerson($handOff, function () use ($request, $handOff) {
            $this->handOffs->photo($handOff, $request->file('photo'));

            return response()->json(['photos' => $handOff->photoCount()]);
        });
    }

    public function scan(Request $request, string $token): JsonResponse
    {
        $handOff = $this->held($request, $token);
        $request->validate(['value' => ['required', 'string', 'max:255']]);

        return $this->asPerson($handOff, function () use ($request, $handOff) {
            $this->handOffs->scan($handOff, (string) $request->input('value'));

            return response()->json(['scans' => count($handOff->resultList())]);
        });
    }

    public function done(Request $request, string $token): JsonResponse
    {
        $this->handOffs->close($this->held($request, $token));

        return response()->json(['closed' => true]);
    }

    /** The open hand off this phone holds, or a refusal. A post never claims: the page must be opened first. */
    private function held(Request $request, string $token): PhoneHandOff
    {
        abort_unless($request->header(self::HEADER) === '1', 403);
        $handOff = $this->handOffs->find($token) ?? abort(410, 'This link has ended. Start again from your computer.');
        abort_unless($handOff->claimed_at !== null && $this->handOffs->claim($handOff, $request->cookie(self::COOKIE), null) === true, 409, 'This link is already in use.');

        return $handOff;
    }

    /**
     * Works in the hand off's client, with every audit entry recorded as the person who started it, through their
     * phone. Nobody is signed in: the person is only the audit log's causer for this request.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function asPerson(PhoneHandOff $handOff, callable $callback): mixed
    {
        if ($handOff->organization !== null) {
            app(Tenancy::class)->useOrganization($handOff->organization);
        }

        CauserResolver::setCauser($handOff->user);
        try {
            return Audit::as('user', $callback, 'their phone');
        } finally {
            CauserResolver::setCauser(null);
        }
    }

    private function page(string $state, ?PhoneHandOff $handOff = null, ?string $token = null, int $status = 200): Response
    {
        return response()->view('hand-offs.phone', [
            'state' => $state,
            'handOff' => $handOff,
            'token' => $token,
            'task' => $handOff ? PhoneHandOffs::task($handOff) : null,
            'name' => $handOff ? PhoneHandOffs::name($handOff->subject) : null,
        ], $status)->withHeaders(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }
}

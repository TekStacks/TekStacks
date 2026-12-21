<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\RenewalResource;
use App\Renewals\Renewals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * GET /v1/renewals: warranties, end of life, loans, licenses and services dated in a
 * range, each kind only with its own permission and plan feature, as the Renewals calendar shows them. One unpaged
 * list, soonest first, for at most a year at a time. The Vault's tokens and certificates are never in it.
 *
 * @group Software and renewals
 *
 * @subgroup Renewals
 */
class RenewalController extends ApiController
{
    public const MAX_DAYS = 366;

    /**
     * List renewals
     *
     * Warranties and end of life (with assets.view), loaners due back, licenses (with licenses.view) and services
     * (with services.view) dated in a range, soonest first. One list, not paged, a year at most. Needs `assets.view`.
     *
     * @queryParam from string YYYY-MM-DD, today by default. No-example
     * @queryParam to string YYYY-MM-DD, 90 days after from by default. No-example
     * @queryParam kind string Any of warranty, end_of_life, loan, license, service, comma separated. No-example
     *
     * @response {"data":[{"object":"renewal","date":"2026-11-02","kind":"service","kind_label":"Services","title":"Renews: summitit.example","detail":"Domain","record":{"id":"svc_Rk4Wm8TqZp","name":"summitit.example"}}]}
     */
    public function __invoke(Request $request, Renewals $renewals): JsonResponse
    {
        $kinds = array_values(array_diff(array_keys(Renewals::KINDS), ['secret']));
        $asked = array_values(array_filter(explode(',', (string) $request->query('kind', ''))));
        $this->validateQuery($request, [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:'.$request->query('from', today()->toDateString())],
            'kind' => ['sometimes', 'string'],
        ]);
        Validator::make(['kind' => $asked], ['kind' => [fn (string $attribute, array $value, \Closure $fail) => array_diff($value, $kinds) === [] || $fail('Each kind is one of: '.implode(', ', $kinds).'.')]])->validate();

        $from = Carbon::parse($request->query('from', today()->toDateString()));
        $to = Carbon::parse($request->query('to', $from->copy()->addDays(90)->toDateString()));
        if ($from->diffInDays($to) > self::MAX_DAYS) {
            Validator::make([], [])->after(fn ($v) => $v->errors()->add('to', 'Ask for at most '.self::MAX_DAYS.' days at a time.'))->validate();
        }

        $entries = $renewals->between($from, $to, $this->token($request), $asked ?: $kinds)
            ->reject(fn (array $entry) => $entry['kind'] === 'secret')->values();

        return RenewalResource::collection($entries)->response();
    }
}

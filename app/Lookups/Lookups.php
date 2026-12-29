<?php

namespace App\Lookups;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Models\Lookup;
use App\Models\User;
use App\Services\Checks\Ip\IpReport;
use App\Services\Checks\Mail\DkimCheck;
use App\Services\Checks\Mail\MailReport;
use App\Services\Checks\Registry\Registration;
use App\Support\Dns\DnsReport;
use App\Writes\Authorize;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The company's lookup history: saves each lookup a Resources tool runs and picks between a saved result and a fresh
 * one. On every plan, for anyone who can use the tools. Saving writes no audit entry: the history is the record.
 * Removing one is permanent, needs lookups.remove and is audited.
 */
final class Lookups
{
    /** Days a complete result stays current. */
    public const CURRENT_DAYS = 30;

    /** Different targets each tool lists. */
    public const RECENT = 10;

    public const DNS = 'dns';

    public const WHOIS = 'whois';

    public const MAIL = 'mail';

    public const IP = 'ip';

    /** Each tool's name, by its key. */
    public const TOOLS = [self::DNS => 'DNS report', self::WHOIS => 'Whois', self::MAIL => 'Mail check', self::IP => 'IP lookup'];

    /**
     * The target's current lookup, or a fresh one from $run, saved. Again skips the saved one.
     *
     * @param  Closure(): ?array{0: array<string, mixed>, 1: bool}  $run  the result and whether it is incomplete, or null when it produced nothing
     * @param  string|null  $selector  the DKIM selector a mail check asks about, part of its target
     * @return array{0: ?Lookup, 1: bool} the lookup, and whether it is a saved one
     */
    public function lookUp(User $person, string $tool, string $target, Closure $run, bool $again = false, ?string $selector = null): array
    {
        if (! $again && ($current = $this->current($tool, $target, $selector)) !== null) {
            return [$current, true];
        }
        $ran = $run();
        if ($ran === null) {
            return [null, false];
        }
        [$result, $incomplete] = $ran;

        return [$this->save($person, $tool, $target, $selector, $result, $incomplete, now()), false];
    }

    /** The target's newest lookup, when it is complete and under 30 days old. */
    public function current(string $tool, string $target, ?string $selector = null): ?Lookup
    {
        $newest = Lookup::query()->with('user')->where('tool', $tool)->where('target', $target)->where('selector', $selector)
            ->latest('created_at')->latest('id')->first();

        return $newest !== null && ! $newest->incomplete && $newest->created_at->gt(now()->subDays(self::CURRENT_DAYS)) ? $newest : null;
    }

    /** One saved lookup of the tool, by its public id, or null when the company has none. */
    public function find(string $tool, string $publicId): ?Lookup
    {
        return Lookup::query()->with('user')->where('tool', $tool)->where('public_id', $publicId)->first();
    }

    /**
     * The newest lookup of each of the tool's last ten different targets, newest first.
     *
     * @return Collection<int, Lookup>
     */
    public function recent(string $tool): Collection
    {
        $newest = Lookup::query()->where('tool', $tool)->groupBy('target', 'selector')->selectRaw('max(id)');

        return Lookup::query()->with('user')->whereIn('id', $newest)->latest('created_at')->latest('id')->limit(self::RECENT)->get();
    }

    /**
     * A lookup from a company export, keeping who ran it and when. The result is checked against what the tool shows.
     *
     * @param  array<string, mixed>|null  $result
     * @param  string|null  $selector  a mail check's DKIM selector
     *
     * @throws ValidationException when the tool is not one that saves, the selector is not one for the tool, or the result
     *                             is not its result for the target
     */
    public function restore(?User $person, string $tool, string $target, ?array $result, bool $incomplete, Carbon $at, ?string $selector = null): Lookup
    {
        // Each tool's rules, the key naming its target, and its words for a result.
        [$rules, $key, $what, $noun] = match ($tool) {
            self::DNS => [DnsReport::savedRules('result'), 'domain', 'a DNS report', 'report'],
            self::WHOIS => [Registration::savedRules('result'), 'domain', 'a Whois lookup', 'lookup'],
            self::MAIL => [MailReport::savedRules('result'), 'domain', 'a mail check', 'check'],
            self::IP => [IpReport::savedRules('result'), 'ip', 'an IP lookup', 'lookup'],
            default => throw ValidationException::withMessages(['tool' => 'tool is not a lookup tool.']),
        };
        if ($selector !== null && $tool !== self::MAIL) {
            throw ValidationException::withMessages(['selector' => 'selector is only for a mail check.']);
        }
        if ($selector !== null && DkimCheck::selector($selector) !== $selector) {
            throw ValidationException::withMessages(['selector' => 'selector is not a DKIM selector.']);
        }
        $check = Validator::make(['result' => $result], $rules);
        if ($check->fails()) {
            throw ValidationException::withMessages(['result' => "result is not {$what}."]);
        }
        $result = $check->validated()['result'];
        if ($result[$key] !== $target) {
            throw ValidationException::withMessages(['result' => "result is not the {$noun} for its target."]);
        }

        return $this->save($person, $tool, $target, $selector, $result, $incomplete, $at);
    }

    /**
     * Deletes a lookup for good. The activity entry names what it was, since nothing else is left.
     *
     * @throws AuthorizationException without lookups.remove
     */
    public function remove(?Actor $actor, Lookup $lookup): void
    {
        Authorize::to($actor, 'lookups.remove');
        $lookup->loadMissing('user')->delete();

        Audit::record('lookup', 'removed', $lookup, [
            'lookup' => $lookup->public_id,
            'tool' => self::TOOLS[$lookup->tool] ?? $lookup->tool,
            'target' => $lookup->target,
            'looked up by' => $lookup->user?->name,
            'looked up at' => $lookup->created_at->toIso8601String(),
        ]);
    }

    /** @param  array<string, mixed>  $result */
    private function save(?User $person, string $tool, string $target, ?string $selector, array $result, bool $incomplete, Carbon $at): Lookup
    {
        $lookup = new Lookup;
        $lookup->tool = $tool;
        $lookup->target = $target;
        $lookup->selector = $selector;
        $lookup->user_id = $person?->getKey();
        $lookup->incomplete = $incomplete;
        $lookup->result = $result;
        $lookup->created_at = $at;
        $lookup->save();

        return $lookup->setRelation('user', $person);
    }
}

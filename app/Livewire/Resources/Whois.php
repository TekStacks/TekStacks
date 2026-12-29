<?php

namespace App\Livewire\Resources;

use App\Lookups\Lookups;
use App\Models\Lookup;
use App\Services\Checks\CheckFailed;
use App\Services\Checks\CheckService;
use App\Services\Checks\Registry\RegistryLookup;
use App\Support\TypedDomain;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Whois: any domain's registrar, dates, statuses and nameservers, from its registry. */
#[Layout('layouts::tenant')]
#[Title('Whois')]
class Whois extends Component
{
    /** Lookups one person may run in a minute. */
    public const PER_MINUTE = 20;

    #[Url]
    public string $domain = '';

    /** A saved lookup opened from Lookup history, by its public id. Not named lookup, which is the Look up again action. */
    #[Url(as: 'lookup')]
    public string $opened = '';

    /** @var array<string, mixed>|null what the last lookup found, ready to show */
    #[Locked]
    public ?array $found = null;

    #[Locked]
    public ?string $problem = null;

    /** When the lookup shown is a saved one: when it was looked up and by whom. */
    #[Locked]
    public ?string $saved = null;

    /** Whether the registry's and registrar's full replies are shown. */
    #[Locked]
    public bool $all = false;

    public function mount(): void
    {
        if ($this->opened !== '') {
            $this->open();
        } elseif (trim($this->domain) !== '') {
            $this->check();
        }
    }

    /** Shows the saved lookup opened from Lookup history, adding no entry. */
    private function open(): void
    {
        $lookup = app(Lookups::class)->find(Lookups::WHOIS, $this->opened);
        if ($lookup === null) {
            $this->problem = 'That saved lookup is not in your company\'s history.';

            return;
        }
        $this->domain = $lookup->target;
        $this->showSaved($lookup);
    }

    /** Shows the typed domain's current saved lookup, or runs a fresh one. */
    public function check(): void
    {
        $this->show(again: false);
    }

    /** Runs a fresh lookup on the typed domain, keeping any saved one in history. */
    public function lookup(): void
    {
        $this->show(again: true);
    }

    /** Shows or hides the full replies. */
    public function showAll(): void
    {
        $this->all = ! $this->all;
    }

    /** Shows the typed domain's current saved lookup, or a fresh one when there is none or $again is set. */
    private function show(bool $again): void
    {
        [$this->found, $this->problem, $this->saved, $this->opened] = [null, null, null, ''];
        $domain = TypedDomain::clean($this->domain);
        if ($domain === null) {
            $this->problem = 'Type a domain name, such as example.com.';

            return;
        }
        $this->domain = $domain;

        [$lookup, $saved] = app(Lookups::class)->lookUp(auth()->user(), Lookups::WHOIS, $domain, fn () => $this->fresh($domain), $again);
        if ($lookup === null) {
            return;
        }
        if ($saved) {
            $this->showSaved($lookup);
        } else {
            $this->found = $lookup->result;
        }
    }

    /** Shows a saved lookup with when it was looked up and by whom. */
    private function showSaved(Lookup $lookup): void
    {
        $this->found = $lookup->result;
        $this->saved = $lookup->created_at->local()->format('M j, Y g:i A').', looked up by '.($lookup->user->name ?? 'someone no longer here');
    }

    /**
     * A fresh lookup, ready to save and incomplete when the registrar's copy could not be read, unless the person has run
     * too many this minute or the registry could not be asked.
     *
     * @return array{0: array<string, mixed>, 1: bool}|null
     */
    private function fresh(string $domain): ?array
    {
        $key = 'whois|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of lookups in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }
        RateLimiter::hit($key, 60);

        try {
            $registration = app(RegistryLookup::class)->registration($domain);
        } catch (CheckFailed $e) {
            CheckService::log('Whois lookup failed', $e, ['asked' => $domain]);
            $this->problem = $e->getMessage();

            return null;
        }

        $day = fn ($date) => $date?->toFormattedDateString();

        return [[
            'domain' => $registration->domain,
            'source' => $registration->source,
            'registrar' => $registration->registrar,
            'registered' => $day($registration->registered),
            'updated' => $day($registration->updated),
            'expires' => $day($registration->expires),
            'statuses' => $registration->statuses,
            'nameservers' => $registration->nameservers,
            'problem' => $registration->problem,
            'replies' => $registration->replies,
        ], $registration->problem !== null];
    }

    public function render(): View
    {
        return view('livewire.resources.whois', ['recent' => app(Lookups::class)->recent(Lookups::WHOIS)]);
    }
}

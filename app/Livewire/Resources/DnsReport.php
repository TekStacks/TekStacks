<?php

namespace App\Livewire\Resources;

use App\Lookups\Lookups;
use App\Models\Lookup;
use App\Support\Dns\DnsReport as Report;
use App\Support\TypedDomain;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** DNS report: any domain's delegation, nameservers, SOA, mail, web and DNSSEC records, and what is wrong with them. */
#[Layout('layouts::tenant')]
#[Title('DNS report')]
class DnsReport extends Component
{
    /** Reports one person may run in a minute. Each asks every nameserver a dozen questions. */
    public const PER_MINUTE = 10;

    #[Url]
    public string $domain = '';

    /** A saved report opened from Lookup history, by its public id. Not named lookup, which is the Look up again action. */
    #[Url(as: 'lookup')]
    public string $opened = '';

    /** @var array<string, mixed>|null the last report, ready to show */
    #[Locked]
    public ?array $report = null;

    #[Locked]
    public ?string $problem = null;

    /** When the report shown is a saved one: when it was looked up and by whom. */
    #[Locked]
    public ?string $saved = null;

    public function mount(): void
    {
        if ($this->opened !== '') {
            $this->open();
        } elseif (trim($this->domain) !== '') {
            $this->check();
        }
    }

    /** Shows the saved report opened from Lookup history, adding no entry. */
    private function open(): void
    {
        $lookup = app(Lookups::class)->find(Lookups::DNS, $this->opened);
        if ($lookup === null) {
            $this->problem = 'That saved report is not in your company\'s history.';

            return;
        }
        $this->domain = $lookup->target;
        $this->showSaved($lookup);
    }

    /** Shows the typed domain's current saved report, or runs a fresh one. */
    public function check(): void
    {
        $this->show(again: false);
    }

    /** Runs a fresh report on the typed domain, keeping any saved one in history. */
    public function lookup(): void
    {
        $this->show(again: true);
    }

    private function show(bool $again): void
    {
        [$this->report, $this->problem, $this->saved, $this->opened] = [null, null, null, ''];
        $domain = TypedDomain::clean($this->domain);
        if ($domain === null) {
            $this->problem = 'Type a domain name, such as example.com.';

            return;
        }
        $this->domain = $domain;

        [$lookup, $saved] = app(Lookups::class)->lookUp(auth()->user(), Lookups::DNS, $domain, fn () => $this->fresh($domain), $again);
        if ($lookup === null) {
            return;
        }
        if ($saved) {
            $this->showSaved($lookup);
        } else {
            $this->report = $lookup->result;
        }
    }

    private function showSaved(Lookup $lookup): void
    {
        $this->report = $lookup->result;
        $this->saved = $lookup->created_at->local()->format('M j, Y g:i A').', looked up by '.($lookup->user->name ?? 'someone no longer here');
    }

    /**
     * A fresh report, ready to save, unless the person has run too many this minute.
     *
     * @return array{0: array<string, mixed>, 1: bool}|null
     */
    private function fresh(string $domain): ?array
    {
        $key = 'dns-report|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of reports in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }
        RateLimiter::hit($key, 60);

        $report = app(Report::class)->build($domain);
        $incomplete = $report['failed'] !== [];
        if ($incomplete) {
            Log::warning('DNS report source failed', ['asked' => $domain, 'failed' => $report['failed']]);
        }
        unset($report['failed']);

        return [$report, $incomplete];
    }

    public function render(): View
    {
        return view('livewire.resources.dns-report', ['recent' => app(Lookups::class)->recent(Lookups::DNS)]);
    }
}

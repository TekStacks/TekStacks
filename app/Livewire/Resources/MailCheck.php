<?php

namespace App\Livewire\Resources;

use App\Lookups\Lookups;
use App\Models\Lookup;
use App\Services\Checks\Mail\DkimCheck;
use App\Services\Checks\Mail\MailReport;
use App\Support\TypedDomain;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Mail check: a domain's mail servers with their certificates, and its SPF, DMARC and DKIM records. */
#[Layout('layouts::tenant')]
#[Title('Mail check')]
class MailCheck extends Component
{
    /** Checks one person may run in a minute. */
    public const PER_MINUTE = 10;

    #[Url]
    public string $domain = '';

    #[Url]
    public string $selector = '';

    /** A saved check opened from Lookup history, by its public id. Not named lookup, which is the Look up again action. */
    #[Url(as: 'lookup')]
    public string $opened = '';

    /** @var array<string, mixed>|null what the last check found, ready to show */
    #[Locked]
    public ?array $found = null;

    #[Locked]
    public ?string $problem = null;

    /** When the check shown is a saved one: when it was looked up and by whom. */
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

    /** Shows the saved check opened from Lookup history, adding no entry. */
    private function open(): void
    {
        $lookup = app(Lookups::class)->find(Lookups::MAIL, $this->opened);
        if ($lookup === null) {
            $this->problem = 'That saved check is not in your company\'s history.';

            return;
        }
        [$this->domain, $this->selector] = [$lookup->target, (string) $lookup->selector];
        $this->showSaved($lookup);
    }

    /** Shows the typed domain's current saved check, or runs a fresh one. */
    public function check(): void
    {
        $this->show(again: false);
    }

    /** Runs a fresh check on the typed domain, keeping any saved one in history. */
    public function lookup(): void
    {
        $this->show(again: true);
    }

    /** Shows the typed domain's current saved check, or a fresh one when there is none or $again is set. */
    private function show(bool $again): void
    {
        [$this->found, $this->problem, $this->saved, $this->opened] = [null, null, null, ''];
        $domain = TypedDomain::clean($this->domain);
        if ($domain === null) {
            $this->problem = 'Type a domain name, such as example.com.';

            return;
        }
        $this->domain = $domain;

        $selector = null;
        if (trim($this->selector) !== '') {
            $selector = DkimCheck::selector($this->selector);
            if ($selector === null) {
                $this->problem = 'A DKIM selector is letters, digits, hyphens and underscores, such as google or selector1.';

                return;
            }
            $this->selector = $selector;
        }

        [$lookup, $saved] = app(Lookups::class)->lookUp(auth()->user(), Lookups::MAIL, $domain, fn () => $this->fresh($domain, $selector), $again, $selector);
        if ($lookup === null) {
            return;
        }
        if ($saved) {
            $this->showSaved($lookup);
        } else {
            $this->found = $lookup->result;
        }
    }

    /** Shows a saved check with when it was looked up and by whom. */
    private function showSaved(Lookup $lookup): void
    {
        $this->found = $lookup->result;
        $this->saved = $lookup->created_at->local()->format('M j, Y g:i A').', looked up by '.($lookup->user->name ?? 'someone no longer here');
    }

    /**
     * A fresh check, ready to save and incomplete when a source did not answer, unless the person has run too many
     * this minute.
     *
     * @return array{0: array<string, mixed>, 1: bool}|null
     */
    private function fresh(string $domain, ?string $selector): ?array
    {
        $key = 'mail-check|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of checks in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }
        RateLimiter::hit($key, 60);

        $found = app(MailReport::class)->build($domain, $selector);

        return [$found, MailReport::incomplete($found)];
    }

    public function render(): View
    {
        return view('livewire.resources.mail-check', ['recent' => app(Lookups::class)->recent(Lookups::MAIL)]);
    }
}

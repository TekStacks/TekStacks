<?php

namespace App\Livewire\Resources;

use App\Lookups\Lookups;
use App\Models\Lookup;
use App\Services\Checks\Ip\IpReport;
use App\Support\PublicAddress;
use App\Support\TypedIp;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** IP lookup: what public sources say about an address (reverse name, network, owner, route, reputation and more), and the person's own address. */
#[Layout('layouts::tenant')]
#[Title('IP lookup')]
class IpLookup extends Component
{
    /** Lookups one person may run in a minute. */
    public const PER_MINUTE = 10;

    #[Url]
    public string $address = '';

    /** A saved lookup opened from Lookup history, by its public id. Not named lookup, which is the Look up again action. */
    #[Url(as: 'lookup')]
    public string $opened = '';

    /** The address this person's request came from, as TekStacks sees it. */
    #[Locked]
    public ?string $yours = null;

    /** @var array<string, mixed>|null what the last lookup found, ready to show */
    #[Locked]
    public ?array $found = null;

    #[Locked]
    public ?string $problem = null;

    /** When the lookup shown is a saved one: when it was looked up and by whom. */
    #[Locked]
    public ?string $saved = null;

    /** Reads the person's own address, and looks up the address in the link when there is one. */
    public function mount(): void
    {
        $this->yours = TypedIp::clean((string) request()->ip());
        if ($this->opened !== '') {
            $this->open();
        } elseif (trim($this->address) !== '') {
            $this->check();
        }
    }

    /** Shows the saved lookup opened from Lookup history, adding no entry. */
    private function open(): void
    {
        $lookup = app(Lookups::class)->find(Lookups::IP, $this->opened);
        if ($lookup === null) {
            $this->problem = 'That saved lookup is not in your company\'s history.';

            return;
        }
        $this->address = $lookup->target;
        $this->showSaved($lookup);
    }

    /** Looks up the address this person's request came from. */
    public function lookupMine(): void
    {
        $this->address = (string) $this->yours;
        $this->lookup();
    }

    /** Shows the typed address's current saved lookup, or runs a fresh one. */
    public function check(): void
    {
        $this->show(again: false);
    }

    /** Runs a fresh lookup on the typed address, keeping any saved one in history. */
    public function lookup(): void
    {
        $this->show(again: true);
    }

    /** Shows the typed address's current saved lookup, or a fresh one when there is none or $again is set. */
    private function show(bool $again): void
    {
        [$this->found, $this->problem, $this->saved, $this->opened] = [null, null, null, ''];
        $ip = TypedIp::clean($this->address);
        if ($ip === null) {
            $this->problem = 'Type an IP address, such as 8.8.8.8 or 2606:4700:4700::1111.';

            return;
        }
        $this->address = $ip;

        if (! PublicAddress::isPublicIp($ip)) {
            $this->problem = "{$ip} is a private or reserved address, so it is not looked up.";

            return;
        }

        // The person's own address is never saved or read from history, so coworkers never learn it.
        if ($ip === $this->yours) {
            $this->found = $this->fresh($ip)[0] ?? null;

            return;
        }

        [$lookup, $saved] = app(Lookups::class)->lookUp(auth()->user(), Lookups::IP, $ip, fn () => $this->fresh($ip), $again);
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
     * A fresh lookup, ready to save and incomplete when a source did not answer, unless the person has run too many
     * this minute.
     *
     * @return array{0: array<string, mixed>, 1: bool}|null
     */
    private function fresh(string $ip): ?array
    {
        $key = 'ip-lookup|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of lookups in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }
        RateLimiter::hit($key, 60);

        $found = app(IpReport::class)->build($ip);

        return [$found, IpReport::incomplete($found)];
    }

    /** Shows the page, offering to look up the person's own address only when it is public. */
    public function render(): View
    {
        return view('livewire.resources.ip-lookup', [
            'yoursIsPublic' => $this->yours !== null && PublicAddress::isPublicIp($this->yours),
            'recent' => app(Lookups::class)->recent(Lookups::IP),
        ]);
    }
}

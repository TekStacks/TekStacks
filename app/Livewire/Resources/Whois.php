<?php

namespace App\Livewire\Resources;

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

    /** @var array<string, mixed>|null what the last lookup found, ready to show */
    #[Locked]
    public ?array $found = null;

    #[Locked]
    public ?string $problem = null;

    public function mount(): void
    {
        if (trim($this->domain) !== '') {
            $this->lookup();
        }
    }

    /** Looks the typed domain up, again when it was looked up before. */
    public function lookup(): void
    {
        [$this->found, $this->problem] = [null, null];
        $domain = TypedDomain::clean($this->domain);
        if ($domain === null) {
            $this->problem = 'Type a domain name, such as example.com.';

            return;
        }
        $this->domain = $domain;

        $key = 'whois|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of lookups in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return;
        }
        RateLimiter::hit($key, 60);

        try {
            $registration = app(RegistryLookup::class)->registration($domain);
        } catch (CheckFailed $e) {
            CheckService::log('Whois lookup failed', $e, ['asked' => $domain]);
            $this->problem = $e->getMessage();

            return;
        }

        $day = fn ($date) => $date?->toFormattedDateString();
        $this->found = [
            'domain' => $registration->domain,
            'source' => $registration->source,
            'registrar' => $registration->registrar,
            'registered' => $day($registration->registered),
            'updated' => $day($registration->updated),
            'expires' => $day($registration->expires),
            'statuses' => $registration->statuses,
            'nameservers' => $registration->nameservers,
        ];
    }

    public function render(): View
    {
        return view('livewire.resources.whois');
    }
}

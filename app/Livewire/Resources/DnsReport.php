<?php

namespace App\Livewire\Resources;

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

    /** @var array<string, mixed>|null the last report, ready to show */
    #[Locked]
    public ?array $report = null;

    #[Locked]
    public ?string $problem = null;

    public function mount(): void
    {
        if (trim($this->domain) !== '') {
            $this->lookup();
        }
    }

    /** Runs the report on the typed domain, again when it was run before. */
    public function lookup(): void
    {
        [$this->report, $this->problem] = [null, null];
        $domain = TypedDomain::clean($this->domain);
        if ($domain === null) {
            $this->problem = 'Type a domain name, such as example.com.';

            return;
        }
        $this->domain = $domain;

        $key = 'dns-report|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of reports in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return;
        }
        RateLimiter::hit($key, 60);

        $this->report = app(Report::class)->build($domain);
        if ($this->report['failed'] !== []) {
            Log::warning('DNS report source failed', ['asked' => $domain, 'failed' => $this->report['failed']]);
        }
    }

    public function render(): View
    {
        return view('livewire.resources.dns-report');
    }
}

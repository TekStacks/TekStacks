<?php

namespace App\Livewire\Resources;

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

    /** @var array<string, mixed>|null what the last check found, ready to show */
    #[Locked]
    public ?array $found = null;

    #[Locked]
    public ?string $problem = null;

    public function mount(): void
    {
        if (trim($this->domain) !== '') {
            $this->check();
        }
    }

    /** Checks the typed domain, again when it was checked before. */
    public function check(): void
    {
        [$this->found, $this->problem] = [null, null];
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

        $key = 'mail-check|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of checks in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return;
        }
        RateLimiter::hit($key, 60);

        $this->found = app(MailReport::class)->build($domain, $selector);
    }

    public function render(): View
    {
        return view('livewire.resources.mail-check');
    }
}

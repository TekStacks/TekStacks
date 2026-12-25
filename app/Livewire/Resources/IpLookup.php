<?php

namespace App\Livewire\Resources;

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

    /** The address this person's request came from, as TekStacks sees it. */
    #[Locked]
    public ?string $yours = null;

    /** @var array<string, mixed>|null what the last lookup found, ready to show */
    #[Locked]
    public ?array $found = null;

    #[Locked]
    public ?string $problem = null;

    /** Reads the person's own address, and looks up the address in the link when there is one. */
    public function mount(): void
    {
        $this->yours = TypedIp::clean((string) request()->ip());
        if (trim($this->address) !== '') {
            $this->lookup();
        }
    }

    /** Looks up the address this person's request came from. */
    public function lookupMine(): void
    {
        $this->address = (string) $this->yours;
        $this->lookup();
    }

    /** Looks the typed address up, again when it was looked up before. */
    public function lookup(): void
    {
        [$this->found, $this->problem] = [null, null];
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

        $key = 'ip-lookup|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            $this->problem = 'That is a lot of lookups in a minute. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return;
        }
        RateLimiter::hit($key, 60);

        $this->found = app(IpReport::class)->build($ip);
    }

    /** Shows the page, offering to look up the person's own address only when it is public. */
    public function render(): View
    {
        return view('livewire.resources.ip-lookup', ['yoursIsPublic' => $this->yours !== null && PublicAddress::isPublicIp($this->yours)]);
    }
}

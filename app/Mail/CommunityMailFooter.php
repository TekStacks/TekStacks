<?php

namespace App\Mail;

use App\Support\SiteLinks;
use App\Tenancy\Tenancy;

/** No closing, the company's admin as the one to tell, the company's name in the reason, and a line pointing at tekstacks.org. */
final class CommunityMailFooter implements MailFooter
{
    private const SITE = 'https://tekstacks.org';

    public function __construct(private readonly SiteLinks $links, private readonly Tenancy $tenancy) {}

    public function signOff(): array
    {
        return [];
    }

    public function notYou(): string
    {
        return 'If this was not you, change your password and tell your TekStacks admin.';
    }

    public function reason(): string
    {
        return $this->tenancy->initialized()
            ? "You are receiving this because you have an account in {$this->tenancy->tenant()->name}'s TekStacks."
            : 'You are receiving this because you have an account in this TekStacks.';
    }

    public function html(): array
    {
        $legal = array_filter([
            $this->links->privacy() ? '[Privacy]('.$this->links->privacy().')' : null,
            $this->links->terms() ? '[Terms]('.$this->links->terms().')' : null,
        ]);

        return array_values(array_filter(['[TekStacks Community, tekstacks.org]('.self::SITE.')', implode(' · ', $legal)]));
    }

    public function text(): array
    {
        return array_values(array_filter([
            'TekStacks Community, tekstacks.org',
            $this->links->privacy() ? 'Privacy: '.$this->links->privacy() : null,
            $this->links->terms() ? 'Terms: '.$this->links->terms() : null,
        ]));
    }
}

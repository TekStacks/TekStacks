<?php

namespace App\Mail;

use Illuminate\Container\Attributes\Bind;

/**
 * What every mail says after its body: the closing, a security notice's last line, why the person gets it, and the
 * lines under that. The core's default speaks for the company's own TekStacks; a package that sends as the hosted
 * service binds its own.
 *
 * @api
 */
#[Bind(CommunityMailFooter::class)]
interface MailFooter
{
    /**
     * The closing under a notification's last line, one entry per line, or an empty list for none.
     *
     * @return list<string>
     */
    public function signOff(): array;

    /** The line ending a security notice: what to do when the change was not the person's own. */
    public function notYou(): string;

    /** Why the person gets this mail, used when the mail gives no reason of its own. */
    public function reason(): string;

    /**
     * The lines under the reason in the HTML footer, as Markdown, one entry per line.
     *
     * @return list<string>
     */
    public function html(): array;

    /**
     * The lines under the reason in the text footer, one entry per line.
     *
     * @return list<string>
     */
    public function text(): array;
}

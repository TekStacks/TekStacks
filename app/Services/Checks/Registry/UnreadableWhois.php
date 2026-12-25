<?php

namespace App\Services\Checks\Registry;

use Illuminate\Support\Str;
use Iodev\Whois\Exceptions\WhoisException;

/** A WHOIS answer that names no domain and does not say the domain is missing, such as a rate limit notice. */
final class UnreadableWhois extends WhoisException
{
    public function __construct(string $answer)
    {
        parent::__construct('Unreadable WHOIS answer: '.Str::limit(trim($answer), 200));
    }
}

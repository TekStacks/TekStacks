<?php

namespace App\Filament;

use Filament\Notifications\Notification as FilamentNotification;

/**
 * Filament's toast, with its title and body shown as text. Filament renders them as sanitized HTML that keeps links and
 * inline styles, so a person's or company's name could cover the page with a link. Bound in place of Filament's class,
 * so every Notification::make() gets it. The array form keeps the raw text, because a notification passes through it on
 * its way to the page and would otherwise be escaped twice.
 */
class Notification extends FilamentNotification
{
    public function getTitle(): ?string
    {
        $title = parent::getTitle();

        return $title === null ? null : e($title);
    }

    public function getBody(): ?string
    {
        $body = parent::getBody();

        return $body === null ? null : e($body);
    }

    public function toArray(): array
    {
        return [...parent::toArray(), 'title' => parent::getTitle(), 'body' => parent::getBody()];
    }
}
